<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCategoryBrandToPoReceiptEntries extends Migration
{
    public function up()
    {
        Schema::table('po_receipt_entries', function (Blueprint $table) {
            $table->string('category')->nullable();
            $table->string('brand')->nullable();
        });
    }

    public function down()
    {
        Schema::table('po_receipt_entries', function (Blueprint $table) {
            $table->dropColumn(['category', 'brand']);
        });
    }
}
