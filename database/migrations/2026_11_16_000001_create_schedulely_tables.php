<?php
/**
 * Filename: 2026_11_16_000001_create_schedulely_tables.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Creates the tables for the last run and ordering attempts.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every table starts with the plugin's code and is listed under `owns` in teme-plugin.json.
     *
     * @since 0.1.0
     */
    public function up(): void
    {
        Schema::create('schedulely_runs', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('started_at')->index();
            $table->boolean('manual');
            $table->integer('scheduled');
            $table->integer('queued');
            $table->integer('failed');
            $table->string('ordered_by', 16);
            $table->string('summary', 500);
        });

        Schema::create('schedulely_reorder_log', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('created_at');
            $table->string('outcome', 16);
            $table->string('model', 120);
            $table->integer('item_count');
            $table->integer('http_code')->nullable();
            $table->integer('usage_tokens')->nullable();
            $table->string('error_code', 64)->default('');
            $table->text('error_message')->nullable();
            $table->text('assistant_excerpt')->nullable();
            $table->text('raw_excerpt')->nullable();
            $table->text('note')->nullable();
        });
    }
};
