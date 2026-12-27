<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->morphs('contactable');
            $table->unsignedBigInteger('contact_id');
            $table->enum('contact_type', ['character', 'corporation', 'alliance', 'faction']);
            $table->boolean('is_blocked')->nullable();
            $table->boolean('is_watched')->nullable();
            $table->float('standing', 10);
            $table->timestamps();

            $table->unique(['contact_id', 'contactable_id', 'contactable_type'], 'contacts_composite_unique');
        });

        Schema::create('contact_labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->index()->constrained('contacts')->cascadeOnDelete();
            $table->unsignedBigInteger('label_id');
            $table->timestamps();
        });

        Schema::create('labels', function (Blueprint $table) {
            $table->id();
            $table->morphs('labelable');
            $table->unsignedBigInteger('label_id');
            $table->text('label_name');
            $table->timestamps();
        });
    }
};
