<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The IPAM database and its tables, created only when missing (down() never drops them), and the section it starts
 * with. Addresses are kept as bytes (inet_pton), so their order is the order of the addresses. No table says which
 * block is inside which: that follows from the numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        $database = config('database.connections.ipam.database');
        DB::statement("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        DB::purge('ipam');

        $this->createMissing('sections', function (Blueprint $table) {
            $table->string('name', 60)->unique();
            // 1 for the section that shows the IP ranges of ISPGrid, null for the others, so there is never a second.
            $table->boolean('is_ispgrid')->nullable()->unique();
        });

        $this->createMissing('vlans', function (Blueprint $table) {
            $table->unsignedSmallInteger('number');
            $table->string('place', 60)->default('');
            $table->string('name', 100)->default('');
            $table->text('note')->nullable();
            $table->unique(['place', 'number']);
        });

        $this->createMissing('blocks', function (Blueprint $table) {
            $table->foreignId('section_id')->constrained('sections');
            $table->unsignedTinyInteger('family');
            $table->binary('first', 16);
            $table->binary('last', 16);
            $table->unsignedTinyInteger('prefix');
            $table->string('name', 100)->default('');
            $table->foreignId('vlan_id')->nullable()->constrained('vlans');
            $table->string('device', 100)->default('');
            $table->boolean('every_address')->default(false);
            $table->boolean('whole')->default(false);
            $table->text('note')->nullable();
            $table->unique(['section_id', 'first', 'prefix']);
        });

        $this->createMissing('addresses', function (Blueprint $table) {
            $table->foreignId('section_id')->constrained('sections');
            $table->unsignedTinyInteger('family');
            $table->binary('address', 16);
            $table->string('state', 10);
            $table->string('hostname', 255)->default('');
            $table->string('device', 100)->default('');
            $table->text('note')->nullable();
            $table->unique(['section_id', 'address']);
        });

        $this->createMissing('nats', function (Blueprint $table) {
            $table->foreignId('section_id')->constrained('sections');
            $table->string('kind', 20);
            $table->string('protocol', 7)->nullable();
            $table->unsignedSmallInteger('private_port_first')->nullable();
            $table->unsignedSmallInteger('private_port_last')->nullable();
            $table->unsignedSmallInteger('public_port_first')->nullable();
            $table->unsignedSmallInteger('public_port_last')->nullable();
            $table->string('name', 100)->default('');
            $table->string('device', 100)->default('');
            $table->text('note')->nullable();
        });

        $this->createMissing('nat_sides', function (Blueprint $table) {
            $table->foreignId('nat_id')->constrained('nats')->cascadeOnDelete();
            $table->string('side', 7);
            $table->unsignedTinyInteger('family');
            $table->binary('first', 16);
            $table->binary('last', 16);
            $table->index(['first', 'last']);
        });

        if (DB::connection('ipam')->table('sections')->doesntExist()) {
            DB::connection('ipam')->table('sections')->insert(['name' => 'Main', 'is_ispgrid' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Nothing: an ISP's address records are only removed with --delete-data, which drops the whole database.
    }

    /**
     * @param  Closure(Blueprint): void  $columns
     */
    private function createMissing(string $table, Closure $columns): void
    {
        $schema = Schema::connection('ipam');

        if (! $schema->hasTable($table)) {
            $schema->create($table, function (Blueprint $blueprint) use ($columns): void {
                $blueprint->id();
                $columns($blueprint);
                $blueprint->timestamps();
            });
        }
    }
};
