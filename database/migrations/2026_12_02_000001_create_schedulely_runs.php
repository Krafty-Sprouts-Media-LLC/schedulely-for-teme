<?php
/**
 * Creates the scheduling run log.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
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
            $table->integer('failed');
            $table->string('ordered_by', 16);
            $table->string('ai_fallback', 32)->nullable();
            $table->string('summary', 500);
        });
    }
};
