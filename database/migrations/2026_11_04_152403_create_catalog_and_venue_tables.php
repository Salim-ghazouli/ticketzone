<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique('uq_categories_slug');
            $table->timestamps();
        });

        Schema::create('venues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('name', 150);
            $table->string('city', 100);
            $table->unsignedInteger('total_capacity');
            $table->timestamps();

            $table->index('city', 'idx_venues_city');
        });

        DB::statement('ALTER TABLE venues ADD CONSTRAINT chk_venues_cap CHECK (total_capacity > 0)');

        Schema::create('venue_layouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('venue_id')
                ->constrained('venues')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->unsignedInteger('version');
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->json('layout_schema_json');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Required target for composite FK on events (F-01 closure)
            $table->unique(['id', 'venue_id'], 'uq_venue_layouts_id_venue');
            $table->unique(['venue_id', 'version'], 'uq_venue_layouts_version');
            $table->index(['venue_id', 'is_active'], 'idx_venue_layouts_active');
        });

        DB::statement('ALTER TABLE venue_layouts ADD CONSTRAINT chk_venue_layouts_ver CHECK (version > 0)');

        Schema::create('seats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('venue_layout_id')
                ->constrained('venue_layouts')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('section_code', 40);
            $table->string('row_label', 20);
            $table->integer('seat_index_in_row');
            $table->string('seat_number', 20);
            $table->double('x_coord');
            $table->double('y_coord');
            $table->decimal('quality_score', 6, 3)->default('0.000');

            $table->unique(
                ['venue_layout_id', 'section_code', 'row_label', 'seat_number'],
                'uq_seats_layout_coord'
            );
        });

        DB::statement('ALTER TABLE seats ADD CONSTRAINT chk_seats_pos CHECK (x_coord >= 0 AND y_coord >= 0 AND seat_index_in_row >= 0)');

        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organizer_user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('venue_id')
                ->constrained('venues')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->unsignedBigInteger('venue_layout_id')->nullable();
            $table->foreignId('category_id')
                ->constrained('categories')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('doors_open_at');
            $table->enum('status', ['draft', 'published', 'sold_out', 'completed', 'cancelled'])->default('draft');
            $table->boolean('resale_allowed')->default(true);
            $table->decimal('max_resale_markup_ratio', 5, 2)->default('1.20');
            $table->unsignedInteger('resale_cutoff_minutes')->default(120);
            $table->unsignedTinyInteger('max_holds_per_user')->default(6);
            $table->unsignedSmallInteger('snapshot_schema_version')->default(1);
            $table->json('layout_snapshot_json')->nullable();
            $table->timestamps();

            $table->foreign(['venue_layout_id', 'venue_id'], 'fk_events_layout_venue')
                ->references(['id', 'venue_id'])
                ->on('venue_layouts')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $table->index(['status', 'category_id', 'starts_at'], 'idx_events_catalog');
            $table->index(['organizer_user_id', 'status'], 'idx_events_organizer');
        });

        DB::statement('
            ALTER TABLE events
            ADD CONSTRAINT chk_events_timestamps CHECK (doors_open_at <= starts_at),
            ADD CONSTRAINT chk_events_cap_holds CHECK (max_resale_markup_ratio BETWEEN 1.00 AND 5.00 AND max_holds_per_user BETWEEN 1 AND 20)
        ');

        // Trigger avoids MySQL Error 3823 (CHECK on FK column venue_layout_id)
        DB::unprepared("
            CREATE TRIGGER trg_events_bi_layout BEFORE INSERT ON events
            FOR EACH ROW BEGIN
                IF NEW.status != 'draft' AND NEW.venue_layout_id IS NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Non-draft event requires a valid venue_layout_id';
                END IF;
            END;
        ");
        DB::unprepared("
            CREATE TRIGGER trg_events_bu_layout BEFORE UPDATE ON events
            FOR EACH ROW BEGIN
                IF NEW.status != 'draft' AND NEW.venue_layout_id IS NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Non-draft event requires a valid venue_layout_id';
                END IF;
            END;
        ");

        Schema::create('event_ticket_tiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')
                ->constrained('events')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('name', 80);
            $table->char('currency', 3)->default('SYP');
            $table->decimal('price', 12, 2);
            $table->decimal('max_resale_price', 12, 2)->nullable();
            $table->string('assigned_gate', 40);
            $table->timestamps();

            $table->unique(['event_id', 'name'], 'uq_event_tiers_name');
        });

        DB::statement('ALTER TABLE event_ticket_tiers ADD CONSTRAINT chk_tiers_prices CHECK (price >= 0 AND (max_resale_price IS NULL OR max_resale_price >= price))');
    }

    public function down(): void
    {
        Schema::dropIfExists('event_ticket_tiers');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_events_bu_layout');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_events_bi_layout');
        Schema::dropIfExists('events');
        Schema::dropIfExists('seats');
        Schema::dropIfExists('venue_layouts');
        Schema::dropIfExists('venues');
        Schema::dropIfExists('categories');
    }
};
