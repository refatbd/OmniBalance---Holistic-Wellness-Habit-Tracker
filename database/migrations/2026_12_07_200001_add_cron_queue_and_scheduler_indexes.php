<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
                $table->index(['queue', 'reserved_at', 'available_at'], 'jobs_queue_reserved_available_idx');
            });
        }

        if (! Schema::hasTable('job_batches')) {
            Schema::create('job_batches', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            });
        }

        if (! Schema::hasTable('failed_jobs')) {
            Schema::create('failed_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }

        if (Schema::hasTable('users') && ! Schema::hasIndex('users', 'users_water_reminder_interval_idx')) {
            Schema::table('users', function (Blueprint $table) {
                $table->index('water_reminder_interval', 'users_water_reminder_interval_idx');
            });
        }

        if (Schema::hasTable('items')) {
            if (! Schema::hasIndex('items', 'items_active_reminder_time_idx')) {
                Schema::table('items', function (Blueprint $table) {
                    $table->index(['is_active', 'reminder_time'], 'items_active_reminder_time_idx');
                });
            }

            if (! Schema::hasIndex('items', 'items_active_stock_idx')) {
                Schema::table('items', function (Blueprint $table) {
                    $table->index(['is_active', 'stock'], 'items_active_stock_idx');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('items')) {
            if (Schema::hasIndex('items', 'items_active_reminder_time_idx')) {
                Schema::table('items', fn (Blueprint $table) => $table->dropIndex('items_active_reminder_time_idx'));
            }
            if (Schema::hasIndex('items', 'items_active_stock_idx')) {
                Schema::table('items', fn (Blueprint $table) => $table->dropIndex('items_active_stock_idx'));
            }
        }

        if (Schema::hasTable('users') && Schema::hasIndex('users', 'users_water_reminder_interval_idx')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropIndex('users_water_reminder_interval_idx'));
        }

        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
    }
};
