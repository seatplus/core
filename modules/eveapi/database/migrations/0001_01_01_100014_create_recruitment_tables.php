<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS "uuid-ossp"');

        Schema::create('enlistments', function (Blueprint $table) {
            $table->unsignedBigInteger('corporation_id')->primary();
            $table->enum('type', ['user', 'character']);
            $table->timestamps();
            $table->string('steps')->nullable();
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->uuid('id')->default(DB::raw('uuid_generate_v4()'))->primary();
            $table->bigInteger('corporation_id');
            $table->morphs('applicationable');
            $table->timestamps();
            $table->enum('status', ['open', 'accepted', 'rejected'])->default('open');
        });

        Schema::create('application_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('application_id')->constrained('applications');
            $table->morphs('causer');
            $table->enum('type', ['comment', 'decision'])->index();
            $table->longText('comment');
            $table->timestamps();
        });
    }
};
