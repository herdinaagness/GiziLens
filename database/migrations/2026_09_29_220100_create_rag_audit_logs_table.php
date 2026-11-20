<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('rag_audit_logs', function (Blueprint $table) {
            // A. IDENTITAS AUDIT
            $table->uuid('id')->primary();
            $table->uuid('audit_uuid')->unique();
            $table->foreignUuid('food_log_id')->nullable()->constrained('food_logs')->onDelete('set null');
            $table->uuid('scan_uuid')->index();
            $table->foreignUuid('user_id')->constrained('users')->onDelete('cascade');
            $table->string('target_type');
            $table->uuid('target_id');

            // B. IDENTITAS INPUT SCAN
            $table->string('image_name')->nullable();
            $table->string('image_hash_sha256', 64)->nullable()->index();
            $table->text('photo_url')->nullable();
            $table->string('food_name_detected');
            $table->text('user_notes')->nullable();

            // C. IDENTITAS KOMPONEN HASIL VISION AI
            $table->uuid('component_uuid')->index();
            $table->integer('component_index')->default(0);
            $table->string('detected_name');
            $table->string('detected_category')->nullable();
            $table->string('detected_processing')->nullable();
            $table->double('estimated_weight_grams')->default(100);
            $table->text('retrieval_query');

            // D. METADATA RETRIEVAL & VECTOR CONFIG
            $table->string('embedding_provider');
            $table->string('embedding_model');
            $table->integer('embedding_dimension');
            $table->string('vector_database');
            $table->string('vector_index');
            $table->string('vector_namespace')->nullable();
            $table->string('vector_metric')->default('cosine');
            $table->integer('top_k')->default(5);

            // E. DATA SETIAP KANDIDAT TOP-K
            $table->string('candidate_vector_id');
            $table->integer('candidate_rank_vector');
            $table->string('tkpi_code')->nullable()->index();
            $table->string('tkpi_name');
            $table->string('tkpi_latin_name')->nullable();
            $table->string('tkpi_category')->nullable();
            $table->string('tkpi_processing')->nullable();
            $table->string('tkpi_origin')->nullable();
            $table->text('tkpi_description')->nullable();

            // F. RAW VECTOR SCORE
            $table->decimal('vector_score', 12, 6);

            // G. BREAKDOWN LEXICAL SCORING
            $table->boolean('exact_match')->default(false);
            $table->decimal('exact_match_bonus', 8, 4)->default(0);
            $table->boolean('substring_match')->default(false);
            $table->decimal('substring_match_bonus', 8, 4)->default(0);
            $table->integer('matched_token_count')->default(0);
            $table->json('matched_tokens')->nullable();
            $table->decimal('token_match_bonus', 8, 4)->default(0);
            $table->decimal('lexical_bonus_total', 8, 4)->default(0);

            // H. AUDIT KATEGORI PANGAN
            $table->string('query_category')->nullable();
            $table->string('candidate_category')->nullable();
            $table->boolean('category_match')->default(true);
            $table->decimal('category_penalty', 8, 4)->default(0);
            $table->string('category_rule_applied')->default('NEUTRAL');

            // I. AUDIT BENTUK/PENGOLAHAN
            $table->string('query_processing')->nullable();
            $table->string('candidate_processing')->nullable();
            $table->boolean('processing_match')->default(true);
            $table->decimal('processing_penalty', 8, 4)->default(0);
            $table->string('processing_rule_applied')->default('NEUTRAL');

            // J. FINAL HYBRID SCORE & RANKING
            $table->decimal('final_hybrid_score', 12, 6);
            $table->integer('candidate_rank_final');

            // K. IDENTIFIKASI VECTOR-ONLY VS HYBRID
            $table->boolean('is_vector_top1')->default(false);
            $table->boolean('is_hybrid_top1')->default(false);
            $table->boolean('rerank_changed_winner')->default(false);
            $table->boolean('is_selected')->default(false)->index();

            // L. SNAPSHOT NILAI TKPI (per 100g)
            $table->double('tkpi_energy_kcal_100g')->default(0);
            $table->double('tkpi_protein_g_100g')->default(0);
            $table->double('tkpi_fat_g_100g')->default(0);
            $table->double('tkpi_carbs_g_100g')->default(0);
            $table->double('tkpi_fiber_g_100g')->default(0);
            $table->double('tkpi_water_g_100g')->default(0);
            $table->double('tkpi_ash_g_100g')->default(0);
            $table->double('tkpi_calcium_mg_100g')->default(0);
            $table->double('tkpi_phosphorus_mg_100g')->default(0);
            $table->double('tkpi_iron_mg_100g')->default(0);
            $table->double('tkpi_sodium_mg_100g')->default(0);
            $table->double('tkpi_potassium_mg_100g')->default(0);
            $table->double('tkpi_copper_mg_100g')->default(0);
            $table->double('tkpi_zinc_mg_100g')->default(0);
            $table->double('tkpi_vit_b1_mg_100g')->default(0);
            $table->double('tkpi_bdd_percent')->nullable();

            // M. PORSI DAN NILAI AKTUAL
            $table->double('portion_multiplier')->default(1.0);
            $table->double('actual_energy_kcal')->nullable();
            $table->double('actual_protein_g')->nullable();
            $table->double('actual_fat_g')->nullable();
            $table->double('actual_carbs_g')->nullable();
            $table->double('actual_fiber_g')->nullable();
            $table->double('actual_water_g')->nullable();
            $table->double('actual_ash_g')->nullable();
            $table->double('actual_calcium_mg')->nullable();
            $table->double('actual_phosphorus_mg')->nullable();
            $table->double('actual_iron_mg')->nullable();
            $table->double('actual_sodium_mg')->nullable();
            $table->double('actual_potassium_mg')->nullable();
            $table->double('actual_copper_mg')->nullable();
            $table->double('actual_zinc_mg')->nullable();
            $table->double('actual_vit_b1_mg')->nullable();

            // N. GROUND TRUTH UNTUK PENELITIAN
            $table->string('ground_truth_tkpi_code')->nullable();
            $table->string('ground_truth_tkpi_name')->nullable();
            $table->string('ground_truth_category')->nullable();
            $table->string('ground_truth_processing')->nullable();
            $table->boolean('is_correct_vector')->nullable();
            $table->boolean('is_correct_hybrid')->nullable()->index();
            $table->string('audited_by')->nullable();
            $table->timestamp('audited_at')->nullable();
            $table->text('audit_notes')->nullable();

            // O. VERSIONING
            $table->string('scoring_version')->default('hybrid-rag-v1')->index();
            $table->string('pipeline_version')->default('v1.0');
            $table->string('app_version')->nullable();

            // P. LATENCY AUDIT
            $table->integer('embedding_latency_ms')->nullable();
            $table->integer('pinecone_latency_ms')->nullable();
            $table->integer('reranking_latency_ms')->nullable();
            $table->integer('component_total_latency_ms')->nullable();
            $table->integer('scan_total_latency_ms')->nullable();

            // Q. TRANSACTION & STATUS
            $table->enum('audit_status', ['COMPLETE', 'PARTIAL', 'FAILED'])->default('COMPLETE');
            $table->text('audit_error_message')->nullable();

            $table->timestamps();

            // Composite indexes for research export querying
            $table->index(['user_id', 'created_at']);
            $table->index(['scan_uuid', 'component_index']);
            $table->index(['scoring_version', 'is_selected']);
            $table->index(['is_selected', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rag_audit_logs');
    }
};
