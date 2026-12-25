<?php

namespace App\Http\Controllers;

use App\Models\PoReceiptEntry;
use App\Models\PortalOrder;
use App\Services\Integration\PoReceiptService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Store-side screen for purchase orders approved in the FTS portal: shows how much of each
 * PO was received at the store, sent direct to site, or supplied from store stock.
 * Entries are never deleted, only voided. Every change is pushed back to the portal.
 */
class PortalOrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = PortalOrder::with(['lines', 'entries'])
            ->whereNull('voided_at')
            ->when($request->project, function ($q, $project) {
                $q->where('project_name', $project);
            })
            ->when($request->supplier, function ($q, $supplier) {
                $q->where('supplier_name', $supplier);
            })
            ->latest()
            ->get();

        // Status is computed from the entries, so it is filtered here, not in SQL.
        $rows = $orders->map(function ($o) {
            $items = $o->breakdown();

            return (object) ['order' => $o, 'status' => $o->statusKey($items), 'percent' => $o->receivedPercent($items)];
        });
        if ($request->status) {
            $rows = $rows->where('status', $request->status);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        $projects = PortalOrder::whereNotNull('project_name')->distinct()->orderBy('project_name')->pluck('project_name');
        $suppliers = PortalOrder::whereNotNull('supplier_name')->distinct()->orderBy('supplier_name')->pluck('supplier_name');

        $outbox = DB::table('integration_messages')->where('direction', 'out')
            ->selectRaw("SUM(status = 'pending') as pending, SUM(status = 'failed') as failed")->first();

        return view('portal-orders.index', compact('rows', 'outbox', 'projects', 'suppliers'));
    }

    public function show(PortalOrder $portalOrder, PoReceiptService $service)
    {
        $portalOrder->load(['lines', 'entries.line', 'entries.recorder', 'entries.sourceStock']);
        $items = $portalOrder->breakdown();

        // Eligible stock per line (same item + unit, General or this PO's project, never this PO's own receipts).
        $stockByLine = [];
        if (!$portalOrder->isVoided() && !$portalOrder->isCancelled() && !$portalOrder->legacy_flow) {
            foreach ($portalOrder->lines as $line) {
                $stockByLine[$line->id] = $service->eligibleStock($portalOrder, $line);
            }
        }

        return view('portal-orders.show', [
            'portalOrder' => $portalOrder,
            'items' => $items,
            'statusKey' => $portalOrder->statusKey($items),
            'percent' => $portalOrder->receivedPercent($items),
            'stockByLine' => $stockByLine,
            'canEnter' => !$portalOrder->isVoided() && !$portalOrder->isCancelled() && !$portalOrder->legacy_flow,
        ]);
    }

    /** Entry screen for one type: every item of the order, with a quantity box each. */
    public function record(PortalOrder $portalOrder, string $type, PoReceiptService $service)
    {
        if ($portalOrder->isVoided() || $portalOrder->isCancelled() || $portalOrder->legacy_flow) {
            return redirect()->route('portal-orders.show', $portalOrder)->withErrors(['entry' => 'No new entries can be recorded for this order.']);
        }

        $portalOrder->load(['lines', 'entries']);

        $stockByLine = [];
        if ($type === 'from_stock') {
            foreach ($portalOrder->lines as $line) {
                $stockByLine[$line->id] = $service->eligibleStock($portalOrder, $line);
            }
        }

        return view('portal-orders.record', [
            'portalOrder' => $portalOrder,
            'type' => $type,
            'items' => $portalOrder->breakdown(),
            'stockByLine' => $stockByLine,
        ]);
    }

    /** Save the entry screen: one delivery entry per item with a quantity (all or nothing). */
    public function storeEntries(Request $request, PortalOrder $portalOrder, string $type, PoReceiptService $service)
    {
        $rules = [
            'submission_uuid' => 'nullable|string|max:40',
            'note' => 'nullable|string|max:1000',
            'quantity' => 'required|array',
            'quantity.*' => 'nullable|numeric|gt:0|max:99999999',
            'entry_date' => 'required|date|before_or_equal:today',
            'category.*' => 'nullable|string|max:255',
            'brand.*' => 'nullable|string|max:255',
        ];
        if (in_array($type, ['store_receipt', 'direct_to_site'], true)) {
            $rules['vendor_dn_number'] = 'required|string|max:100';
        }
        if ($type === 'store_receipt') {
            $rules['store_location'] = 'required|string|max:255';
            $rules['stock_scope'] = 'nullable|in:general,project';
        }
        if ($type === 'direct_to_site') {
            $rules['site_receiver_name'] = 'required|string|max:255';
            $rules['dn_file'] = 'required|file|mimes:jpg,jpeg,png,pdf|max:5120';
        }
        if ($type === 'from_stock') {
            $rules['source_stock_item_id.*'] = 'nullable|integer|exists:incoming_material_items,id';
            $rules['issue_destination'] = 'required|string|max:255';
        }

        $data = $request->validate($rules);

        // Items left blank are simply not recorded.
        $quantities = array_filter($data['quantity'], function ($q) {
            return $q !== null && $q !== '';
        });
        if (!$quantities) {
            return back()->withInput()->withErrors(['quantity' => 'Enter a quantity for at least one item.']);
        }

        $names = $portalOrder->lines()->pluck('material_name', 'id');
        $uuid = $data['submission_uuid'] ?? null;
        $rows = [];
        foreach ($quantities as $lineId => $quantity) {
            $name = $names[$lineId] ?? 'Item';

            // Stock rows keep 2 decimals.
            if ($type !== 'direct_to_site' && abs(round($quantity, 2) - $quantity) > 0.0000001) {
                return back()->withInput()->withErrors(['quantity' => $name . ': quantity can have at most 2 decimals for entries that move stock.']);
            }
            $source = $data['source_stock_item_id'][$lineId] ?? null;
            if ($type === 'from_stock' && !$source) {
                return back()->withInput()->withErrors(['source_stock_item_id' => $name . ': choose the stock row to take from.']);
            }

            $category = trim($data['category'][$lineId] ?? '');
            $brand = trim($data['brand'][$lineId] ?? '');
            if ($category === '' || $brand === '') {
                return back()->withInput()->withErrors(['category' => $name . ': enter the category and brand.']);
            }

            $rows[] = array_merge($data, [
                'type' => $type,
                'label' => $name,
                'portal_order_line_id' => $lineId,
                'quantity' => $quantity,
                'category' => $category,
                'brand' => $brand,
                'source_stock_item_id' => $source,
                'submission_uuid' => $uuid ? $uuid . '-' . $lineId : null,
            ]);
        }

        try {
            $saved = $service->recordEntries($portalOrder, $rows, $request->file('dn_file'), auth()->id());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['entry' => $e->getMessage() . ' Nothing was saved.']);
        }

        return redirect()->route('portal-orders.show', $portalOrder)->with('success', $saved
            ? $saved . ($saved === 1 ? ' entry' : ' entries') . ' recorded and sent to the FTS portal.'
            : 'This submission was already recorded; nothing was changed.');
    }

    public function voidEntry(Request $request, PortalOrder $portalOrder, PoReceiptEntry $entry, PoReceiptService $service)
    {
        abort_unless($entry->portal_order_id === $portalOrder->id, 404);
        $data = $request->validate(['void_reason' => 'required|string|max:1000']);

        try {
            $service->voidEntry($entry, $data['void_reason'], auth()->id());
        } catch (DomainException $e) {
            return back()->withErrors(['void' => $e->getMessage()]);
        }

        return redirect()->route('portal-orders.show', $portalOrder)->with('success', 'Entry voided and the portal updated.');
    }

    /** Signed DN photo/PDF of a direct-to-site entry; only through this authenticated route. */
    public function downloadDn(PortalOrder $portalOrder, PoReceiptEntry $entry)
    {
        abort_unless($entry->portal_order_id === $portalOrder->id, 404);
        abort_unless($entry->dn_file_path && Storage::exists($entry->dn_file_path), 404);

        return Storage::download($entry->dn_file_path, 'DN-' . ($entry->vendor_dn_number ?: $entry->id) . '.' . pathinfo($entry->dn_file_path, PATHINFO_EXTENSION));
    }

    /** Manually resend the current state (e.g. after the portal was down). */
    public function resync(PortalOrder $portalOrder, PoReceiptService $service)
    {
        $id = null;
        abort_if($portalOrder->isVoided(), 403, 'Voided purchase orders are archived.');
        DB::transaction(function () use ($portalOrder, $service, &$id) {
            $locked = PortalOrder::lockForUpdate()->findOrFail($portalOrder->id);
            $id = $service->bumpAndQueue($locked);
        });
        $service->deliverQuietly($id);

        return back()->with('success', 'Current status re-sent to the FTS portal.');
    }
}
