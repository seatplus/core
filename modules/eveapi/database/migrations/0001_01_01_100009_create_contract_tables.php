<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->bigIncrements('contract_id');
            $table->unsignedBigInteger('acceptor_id');
            $table->unsignedBigInteger('assignee_id');
            $table->string('availability');
            $table->dateTime('date_expired');
            $table->dateTime('date_issued');
            $table->boolean('for_corporation');
            $table->unsignedBigInteger('issuer_corporation_id');
            $table->unsignedBigInteger('issuer_id');
            $table->string('status');
            $table->string('type');
            $table->double('buyout')->nullable();
            $table->double('collateral')->nullable();
            $table->dateTime('date_accepted')->nullable();
            $table->dateTime('date_completed')->nullable();
            $table->unsignedBigInteger('days_to_complete')->nullable();
            $table->double('price')->nullable();
            $table->double('reward')->nullable();
            $table->unsignedBigInteger('end_location_id')->nullable();
            $table->unsignedBigInteger('start_location_id')->nullable();
            $table->string('title')->nullable();
            $table->double('volume')->nullable();
            $table->timestamps();
        });

        Schema::create('contract_items', function (Blueprint $table) {
            $table->bigIncrements('record_id');
            $table->foreignId('contract_id')->index()->constrained('contracts', 'contract_id');
            $table->boolean('is_included');
            $table->boolean('is_singleton');
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('type_id');
            $table->bigInteger('raw_quantity')->nullable();
            $table->timestamps();
        });

        Schema::create('contractables', function (Blueprint $table) {
            $table->foreignId('contract_id')->constrained('contracts', 'contract_id');
            $table->morphs('contractable');
        });
    }
};
