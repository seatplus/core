<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mails', function (Blueprint $table) {
            $table->bigInteger('id')->primary();
            $table->string('subject');
            $table->bigInteger('from');
            $table->dateTime('timestamp')->index();
            $table->boolean('is_read')->default(false);
            $table->longText('body')->nullable();
            $table->timestamps();
        });

        Schema::create('mail_recipients', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('mail_id');
            $table->morphs('receivable');
            $table->timestamps();

            $table->unique(['mail_id', 'receivable_id']);
        });
    }
};
