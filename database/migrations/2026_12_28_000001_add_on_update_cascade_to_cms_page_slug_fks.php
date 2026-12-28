<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allow renaming `pages.slug` to cascade automatically to CMS child tables
     * (`section_configs`, `custom_section_data`) on both MySQL and SQLite.
     */
    public function up(): void
    {
        Schema::table('section_configs', function (Blueprint $table) {
            $table->dropForeign(['page_slug']);
            $table->foreign('page_slug')
                ->references('slug')
                ->on('pages')
                ->onUpdate('cascade')
                ->onDelete('cascade');
        });

        Schema::table('custom_section_data', function (Blueprint $table) {
            $table->dropForeign(['page_slug']);
            $table->foreign('page_slug')
                ->references('slug')
                ->on('pages')
                ->onUpdate('cascade')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('section_configs', function (Blueprint $table) {
            $table->dropForeign(['page_slug']);
            $table->foreign('page_slug')
                ->references('slug')
                ->on('pages')
                ->onDelete('cascade');
        });

        Schema::table('custom_section_data', function (Blueprint $table) {
            $table->dropForeign(['page_slug']);
            $table->foreign('page_slug')
                ->references('slug')
                ->on('pages')
                ->onDelete('cascade');
        });
    }
};
