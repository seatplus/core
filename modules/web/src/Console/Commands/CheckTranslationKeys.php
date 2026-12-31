<?php

declare(strict_types=1);

namespace Seatplus\Web\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use ReflectionClass;
use Seatplus\Auth\AuthenticationServiceProvider;
use Seatplus\Web\Support\Locales;
use Seatplus\Web\Support\TranslatableTexts;

class CheckTranslationKeys extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'seatplus:i18n:missing-keys
                            {--strict : Exit with a non-zero code when any locale is missing keys}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Report translation keys and texts that a locale is missing';

    public function handle(): int
    {
        $langPath = dirname(__DIR__, 3).'/resources/lang';
        $fallback = config('app.fallback_locale', 'en');

        if (! is_dir("{$langPath}/{$fallback}")) {
            $this->error("Fallback locale directory [{$fallback}] not found in {$langPath}.");

            return self::FAILURE;
        }

        $authPath = Lang::getLoader()->namespaces()['auth'];
        $keysOf = fn (string $locale): array => [
            ...$this->keysFor("{$langPath}/{$locale}"),
            ...$this->keysFor("{$authPath}/{$locale}", 'auth::'),
        ];

        $fallbackKeys = $keysOf($fallback);
        $texts = array_values(array_unique([...$this->textsWithoutGroup($fallback), ...$this->sidebarTexts()]));
        $hasGaps = false;

        foreach (Locales::available() as $locale) {
            if ($locale === $fallback) {
                continue;
            }

            $jsonFile = "{$langPath}/{$locale}.json";
            $localeTexts = File::exists($jsonFile) ? array_keys(File::json($jsonFile, JSON_THROW_ON_ERROR)) : [];

            $missing = [...array_diff($fallbackKeys, $keysOf($locale)), ...array_diff($texts, $localeTexts)];
            $total = count($fallbackKeys) + count($texts);

            if ($missing === []) {
                $this->info(sprintf('[%s] complete (%d keys).', $locale, $total));

                continue;
            }

            $hasGaps = true;
            $this->warn(sprintf('[%s] missing %d of %d keys:', $locale, count($missing), $total));

            foreach ($missing as $key) {
                $this->line("  - {$key}");
            }
        }

        if ($hasGaps && $this->option('strict')) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * The literal texts in the code that need an entry in the JSON file of a locale.
     *
     * @return list<string>
     */
    private function textsWithoutGroup(string $fallback): array
    {
        $texts = TranslatableTexts::inDirectories([
            resource_path('js'),
            dirname(__DIR__, 2),
            dirname((string) new ReflectionClass(AuthenticationServiceProvider::class)->getFileName()),
        ]);

        return array_values(array_filter(
            $texts,
            fn (string $text): bool => ! $this->isGroupKey($text) || ! Lang::has($text, $fallback, false),
        ));
    }

    /**
     * The sidebar translates its names on every page, so no call contains them literally.
     *
     * @return list<string>
     */
    private function sidebarTexts(): array
    {
        /** @var array<string, list<array{name: string}>> $categories */
        $categories = require dirname(__DIR__, 3).'/config/package.sidebar.php';

        return [...array_map(ucfirst(...), array_keys($categories)), ...array_column(Arr::collapse($categories), 'name')];
    }

    private function isGroupKey(string $text): bool
    {
        return preg_match('/^(?:[\w-]+::)?[\w-]+(?:\.[\w-]+)+$/', $text) === 1;
    }

    /**
     * Flatten every translation file in a locale directory to dot-notated `group.key` paths.
     *
     * @return list<string>
     */
    private function keysFor(string $dir, string $namespace = ''): array
    {
        $keys = [];

        foreach (glob("{$dir}/*.php") ?: [] as $file) {
            $group = basename($file, '.php');
            $translations = require $file;

            if (! is_array($translations)) {
                continue;
            }

            foreach (array_keys(Arr::dot($translations)) as $key) {
                $keys[] = "{$namespace}{$group}.{$key}";
            }
        }

        return $keys;
    }
}
