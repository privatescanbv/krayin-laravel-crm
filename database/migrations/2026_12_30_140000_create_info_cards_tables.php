<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Info cards (ticket #282): a card has a fixed identity (name, template, product/group links); the content lives per
 * language in a variant with a draft and immutable published versions. An order only stores the relation to a card,
 * never a version or language: the latest publication stays leading. Description and content are encrypted (text
 * columns); all times are UTC. Cards are never deleted (out of scope), so versions and order relations keep their card.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('info_cards', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable()->comment('Versleuteld');
            $table->string('template', 32);
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('info_card_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('info_card_id')->constrained('info_cards');
            $table->string('language', 2);
            $table->text('draft_content')->nullable()->comment('Versleuteld');
            $table->boolean('has_draft_changes')->default(true)->comment('Concept wijkt af van de laatste publicatie');
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['info_card_id', 'language'], 'info_card_variants_card_language_unique');
        });

        Schema::create('info_card_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('info_card_variant_id')->constrained('info_card_variants');
            $table->unsignedInteger('version');
            $table->text('content')->comment('Versleuteld');
            $table->boolean('is_relevant_change');
            $table->unsignedInteger('published_by')->nullable();
            $table->foreign('published_by')->references('id')->on('users')->nullOnDelete();
            $table->string('published_by_name')->nullable()->comment('Naam op het moment van publiceren');
            $table->dateTime('published_at');
            $table->unique(['info_card_variant_id', 'version'], 'info_card_versions_variant_version_unique');
        });

        Schema::create('info_card_product', function (Blueprint $table) {
            $table->foreignId('info_card_id')->constrained('info_cards')->cascadeOnDelete();
            $table->unsignedInteger('product_id');
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->primary(['info_card_id', 'product_id']);
            $table->index('product_id');
        });

        Schema::create('info_card_product_group', function (Blueprint $table) {
            $table->foreignId('info_card_id')->constrained('info_cards')->cascadeOnDelete();
            $table->foreignId('product_group_id')->constrained('product_groups')->cascadeOnDelete();
            $table->primary(['info_card_id', 'product_group_id']);
            $table->index('product_group_id');
        });

        Schema::create('order_info_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('info_card_id')->constrained('info_cards');
            $table->string('source', 16)->comment('automatic of manual');
            $table->unsignedInteger('added_by')->nullable();
            $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
            $table->dateTime('created_at');
            $table->unique(['order_id', 'info_card_id'], 'order_info_cards_order_card_unique');
            $table->index('info_card_id');
        });

        // One row per order once the automatic selection ran; a second confirmation never selects again.
        Schema::create('order_info_card_selections', function (Blueprint $table) {
            $table->foreignId('order_id')->primary()->constrained('orders')->cascadeOnDelete();
            $table->unsignedInteger('selected_by')->nullable();
            $table->foreign('selected_by')->references('id')->on('users')->nullOnDelete();
            $table->dateTime('selected_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_info_card_selections');
        Schema::dropIfExists('order_info_cards');
        Schema::dropIfExists('info_card_product_group');
        Schema::dropIfExists('info_card_product');
        Schema::dropIfExists('info_card_versions');
        Schema::dropIfExists('info_card_variants');
        Schema::dropIfExists('info_cards');
    }
};
