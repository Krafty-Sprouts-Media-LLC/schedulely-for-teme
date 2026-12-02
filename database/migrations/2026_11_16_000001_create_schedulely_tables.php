<?php
/**
 * Filename: 2026_11_16_000001_create_schedulely_tables.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Creates the scheduling run log.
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
            $table->string('ai_fallback', 32)->nullable();
            $table->string('summary', 500);
        });
    }
};
