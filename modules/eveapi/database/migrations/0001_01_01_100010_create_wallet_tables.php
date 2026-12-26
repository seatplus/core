<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_journals', function (Blueprint $table) {
            $table->id();
            $table->morphs('wallet_journable');
            $table->dateTime('date')->index();
            $table->text('description');
            $table->string('ref_type');
            $table->double('amount')->nullable();
            $table->double('balance')->nullable();
            $table->nullableMorphs('contextable');
            $table->bigInteger('first_party_id')->nullable();
            $table->bigInteger('second_party_id')->nullable();
            $table->text('reason')->nullable();
            $table->double('tax')->nullable();
            $table->bigInteger('tax_receiver_id')->nullable();
            $table->timestamps();
            $table->integer('division')->nullable();

            $table->index('wallet_journable_id');
            $table->index(['wallet_journable_id', 'date']);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->bigIncrements('transaction_id');
            $table->morphs('wallet_transactionable', 'morph');
            $table->bigInteger('client_id');
            $table->dateTime('date')->index();
            $table->boolean('is_buy');
            $table->boolean('is_personal');
            $table->bigInteger('journal_ref_id');
            $table->bigInteger('location_id');
            $table->bigInteger('quantity');
            $table->bigInteger('type_id');
            $table->double('unit_price');
            $table->timestamps();
            $table->integer('division')->nullable();

            $table->index('wallet_transactionable_id');
            $table->index(['wallet_transactionable_id', 'date']);
        });

        Schema::create('balances', function (Blueprint $table) {
            $table->id();
            $table->morphs('balanceable');
            $table->double('balance');
            $table->integer('division')->nullable();
            $table->timestamps();

            $table->unique(['balanceable_id', 'balanceable_type', 'division']);
        });
    }
};
