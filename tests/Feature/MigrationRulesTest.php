<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const MIGRATION_CLASSES = [Migration::class, Blueprint::class, Builder::class, Expression::class, DB::class, Schema::class, Collection::class];

/** @return list<string> */
function migrationFiles(): array
{
    return [
        ...glob(base_path('database/migrations/*.php')),
        ...glob(base_path('modules/*/database/migrations/*.php')),
        ...glob(base_path('tests/Fixtures/*/database/migrations/*.php')),
    ];
}

function isPlainPhpClass(string $name): bool
{
    return (class_exists($name) || interface_exists($name))
        && in_array((new ReflectionClass($name))->getExtensionName(), ['Core', 'date', 'json', 'SPL', 'standard'], true);
}

/** @return list<string> */
function migrationViolations(string $code): array
{
    $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $token): bool => ! $token->isIgnorable()));
    $names = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];
    $imported = [];
    $violations = [];

    foreach ($tokens as $index => $token) {
        $previous = $tokens[$index - 1] ?? null;
        $next = $tokens[$index + 1] ?? null;

        if ($token->is(T_EVAL) || $token->is([T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE])) {
            $violations[] = "{$token->text} is not allowed";
        }

        if ($token->is(T_VARIABLE) && $next?->text === '(') {
            $violations[] = "the dynamic call {$token->text}() is not allowed";
        }

        $isDynamicClass = $token->is(T_NEW)
            ? $next?->is([T_VARIABLE, '('])
            : $next?->is(T_DOUBLE_COLON) && $token->text !== '$this' && $token->is([T_VARIABLE, T_CONSTANT_ENCAPSED_STRING, ')', ']', '"']);

        if ($isDynamicClass) {
            $violations[] = 'a dynamic class is not allowed';
        }

        if (! $token->is($names) || in_array(strtolower($token->text), ['self', 'parent'], true)) {
            continue;
        }

        $name = ltrim($token->text, '\\');

        if ($previous?->is(T_FUNCTION)) {
            if (strtolower($name) === 'down') {
                $violations[] = 'down() is not allowed';
            }

            continue;
        }

        if ($previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_CONST])) {
            continue;
        }

        if ($next?->text === '(' && ! $previous?->is([T_NEW, T_ATTRIBUTE])) {
            $isNative = function_exists($name) && (new ReflectionFunction($name))->isInternal();

            if ($name !== 'now' && (! $isNative || in_array(strtolower($name), ['call_user_func', 'call_user_func_array'], true))) {
                $violations[] = "the function {$name}() is not allowed";
            }

            continue;
        }

        $isClass = $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE])
            || $next?->is(T_DOUBLE_COLON)
            || $previous?->is([T_NEW, T_EXTENDS, T_USE]);

        if (! $isClass || in_array($name, $imported, true)) {
            continue;
        }

        if (! in_array($name, MIGRATION_CLASSES, true) && ! isPlainPhpClass($name)) {
            $violations[] = "the class {$name} is not allowed";

            continue;
        }

        if ($previous?->is(T_USE)) {
            $imported[] = class_basename($name);
        }
    }

    return $violations;
}

it('keeps every migration independent of application code', function () {
    $violations = collect(migrationFiles())
        ->mapWithKeys(fn (string $file): array => [str_replace(base_path().'/', '', $file) => migrationViolations(file_get_contents($file))])
        ->filter();

    expect(migrationFiles())->not->toBeEmpty()
        ->and($violations->all())->toBe([]);
});

it('detects a violation', function (string $code, string $violation) {
    expect(migrationViolations("<?php\n{$code}"))->toContain($violation);
})->with([
    'model' => ['use Seatplus\Eveapi\Models\Schedules;', 'the class Seatplus\Eveapi\Models\Schedules is not allowed'],
    'aliased model' => ['use Seatplus\Auth\Models\User as DB;', 'the class Seatplus\Auth\Models\User is not allowed'],
    'grouped import' => ['use Seatplus\Auth\Models\{User, Role};', 'the class Seatplus\Auth\Models is not allowed'],
    'app class' => ['new \App\Upgrade\Installation();', 'the class App\Upgrade\Installation is not allowed'],
    'plugin class' => ['Acme\Plugin\Setup::run();', 'the class Acme\Plugin\Setup is not allowed'],
    'class constant' => ['$job = \Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob::class;', 'the class Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob is not allowed'],
    'Artisan facade' => ['use Illuminate\Support\Facades\Artisan;', 'the class Illuminate\Support\Facades\Artisan is not allowed'],
    'global facade alias' => ['Artisan::call("cache:clear");', 'the class Artisan is not allowed'],
    'dispatch' => ['dispatch($job);', 'the function dispatch() is not allowed'],
    'package config' => ['config("permission.table_names");', 'the function config() is not allowed'],
    'container' => ['app("cache")->forget("key");', 'the function app() is not allowed'],
    'indirect call' => ['call_user_func("config", "app.name");', 'the function call_user_func() is not allowed'],
    'dynamic call' => ['$function("app.name");', 'the dynamic call $function() is not allowed'],
    'static call on a variable' => ['$job::dispatch();', 'a dynamic class is not allowed'],
    'static call on a string' => ['"Seatplus\\Job"::dispatch();', 'a dynamic class is not allowed'],
    'dynamic instance' => ['(new $class)->run();', 'a dynamic class is not allowed'],
    'imported global alias' => ["use Artisan;\nArtisan::call('about');", 'the class Artisan is not allowed'],
    'extension class' => ['new \Redis();', 'the class Redis is not allowed'],
    'include' => ['require "helpers.php";', 'require is not allowed'],
    'down' => ['return new class { public function down(): void {} };', 'down() is not allowed'],
]);

it('accepts what a migration needs', function () {
    expect(migrationViolations(<<<'PHP'
        <?php
        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\DB;
        use Illuminate\Support\Facades\Schema;
        return new class extends Migration
        {
            private const TABLE = 'contracts';
            #[\Override]
            public function up(): void
            {
                Schema::table('contracts', function (Blueprint $table) {
                    $table->string('note')->default(DB::raw("''"));
                });
                DB::table('schedules')->insert(['job' => 'Seatplus\Eveapi\Jobs\Example', 'created_at' => now(), 'expression' => implode(' ', ['*'])]);
                DB::table(self::TABLE)->orderBy('contract_id')->each(fn (\stdClass $row) => $this->backfill($row));
                if (false) { throw new \RuntimeException('Broken'); }
            }
            private function backfill(\stdClass $row): void {}
        };
        PHP))->toBe([]);
});

it('gives every migration a unique name', function () {
    $names = array_map(fn (string $file): string => basename($file, '.php'), migrationFiles());

    expect(array_values(array_diff_assoc($names, array_unique($names))))->toBe([]);
});

it('runs the installation table first, then the baseline from the lowest module up, then everything else', function () {
    $position = fn (string $file): int => match (true) {
        ! str_starts_with(basename($file), '0001_01_01_') => 5,
        str_contains($file, '/modules/eveapi/') => 1,
        str_contains($file, '/modules/auth/') => 2,
        str_contains($file, '/modules/web/') => 3,
        default => str_ends_with($file, '0001_01_01_000000_create_seatplus_installation_table.php') ? 0 : 4,
    };

    $files = array_values(app('migrator')->getMigrationFiles([database_path('migrations'), ...app('migrator')->paths()]));
    $positions = array_map($position, $files);
    $sorted = $positions;
    sort($sorted);

    expect($positions)->toBe($sorted)
        ->and(array_values(array_unique(array_diff($positions, [5]))))->toBe([0, 1, 2, 3, 4]);
});
