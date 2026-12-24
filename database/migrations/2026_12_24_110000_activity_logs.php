<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Who created / changed / deleted what, and the old → new values. Written automatically for accounting and stock documents.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activity_logs')) return;
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->string('subject_type', 60);
            $t->unsignedBigInteger('subject_id');
            $t->string('subject_label', 120)->nullable();   // e.g. VTX-GRN-00012-26, kept even if the record is deleted
            $t->string('event', 30);                       // created, updated, deleted, restored, lines changed …
            $t->json('changes')->nullable();               // {field: [old, new]} or line snapshots
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('source', 10)->nullable();          // web / app / system
            $t->timestamp('created_at')->useCurrent();
            $t->index(['subject_type', 'subject_id']);
            $t->index('created_at');
            $t->index('user_id');
        });
    }

    public function down(): void { Schema::dropIfExists('activity_logs'); }
};
