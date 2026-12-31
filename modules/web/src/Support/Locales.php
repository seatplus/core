<?php

declare(strict_types=1);

namespace Seatplus\Web\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Translation\FileLoader;

class Locales
{
    /**
     * The UI locales the app offers — the union of locale directories across every
     * registered translation namespace (web, auth, and any plugin such as
     * `notifications::`) and of all JSON files. Ship `resources/lang/<code>` or `<code>.json`
     * from any package and it becomes offerable; display names are rendered client-side via the browser's Intl.DisplayNames.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        $locales = [];

        $loader = resolve('translator')->getLoader();

        foreach ($loader->namespaces() as $path) {
            if (! is_dir($path)) {
                continue;
            }

            foreach (File::directories($path) as $dir) {
                $locales[] = basename($dir);
            }
        }

        // Only the file loader reads JSON files, the contract does not know their paths.
        $jsonPaths = $loader instanceof FileLoader ? [...$loader->jsonPaths(), ...$loader->paths()] : [];

        foreach ($jsonPaths as $path) {
            foreach (File::glob("{$path}/*.json") as $file) {
                $locales[] = basename((string) $file, '.json');
            }
        }

        $locales = array_unique($locales);
        sort($locales);

        return $locales === [] ? [(string) config('app.fallback_locale')] : $locales;
    }
}
