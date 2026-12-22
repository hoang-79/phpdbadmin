<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Zeilen aus Zieldatenbanken im Änderungsverlauf (D-09) verschlüsselt ablegen. Bestehende Einträge bleiben umkehrbar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('change_snapshots', function (Blueprint $table) {
            $table->longText('key')->change();
            $table->longText('before')->nullable()->change();
            $table->longText('after')->nullable()->change();
        });

        $this->rewrite(fn (string $value): string => Crypt::encryptString($value));
    }

    public function down(): void
    {
        $this->rewrite(fn (string $value): string => Crypt::decryptString($value));

        Schema::table('change_snapshots', function (Blueprint $table) {
            $table->json('key')->using('"key"::json')->change();
            $table->json('before')->nullable()->using('"before"::json')->change();
            $table->json('after')->nullable()->using('"after"::json')->change();
        });
    }

    /**
     * @param  Closure(string): string  $convert
     */
    private function rewrite(Closure $convert): void
    {
        DB::table('change_snapshots')->select(['id', 'key', 'before', 'after'])->chunkById(200, function ($rows) use ($convert): void {
            foreach ($rows as $row) {
                DB::table('change_snapshots')->where('id', $row->id)->update(array_map(
                    fn (?string $value): ?string => $value === null ? null : $convert($value),
                    ['key' => $row->key, 'before' => $row->before, 'after' => $row->after],
                ));
            }
        });
    }
};
