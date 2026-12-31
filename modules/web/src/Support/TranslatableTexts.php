<?php

declare(strict_types=1);

namespace Seatplus\Web\Support;

use Symfony\Component\Finder\Finder;

class TranslatableTexts
{
    private const string CALL_WITH_LITERALS = <<<'REGEX'
        ~(?(DEFINE)
            (?<string>'(?:\\.|[^'\\])*+'|"(?:\\.|[^"\\])*+"|`(?:\\.|[^`\\])*+`)
            (?<brackets>\((?:[^()'"`]|(?&string)|(?&brackets))*+\))
            (?<condition>(?:\?\.|\?\?|[^()'"`,?]|(?&string)|(?&brackets))++\?)
        )
        (?<![\w$])(?:trans|trans_choice|__)\(\s*
        (?:(?<text>(?&string))|(?&condition)\s*(?<then>(?&string))\s*:\s*(?<else>(?&string)))
        \s*[,)]~sx
        REGEX;

    /**
     * @param  list<string>  $directories
     * @return list<string>
     */
    public static function inDirectories(array $directories): array
    {
        $directories = array_values(array_filter($directories, is_dir(...)));

        if ($directories === []) {
            return [];
        }

        $files = Finder::create()->files()->in($directories)->name(['*.vue', '*.js', '*.php'])->sortByName();
        $texts = [];

        foreach ($files as $file) {
            array_push($texts, ...self::in($file->getContents()));
        }

        return array_values(array_unique($texts));
    }

    /**
     * @return list<string>
     */
    public static function in(string $code): array
    {
        preg_match_all(self::CALL_WITH_LITERALS, $code, $calls, PREG_SET_ORDER);

        $texts = [];

        foreach ($calls as $call) {
            foreach (array_filter([$call['text'], $call['then'] ?? '', $call['else'] ?? '']) as $literal) {
                $text = substr($literal, 1, -1);
                $hasVariable = $literal[0] !== "'" && preg_match('/\$[{a-z_]/i', $text) === 1;

                if (! $hasVariable) {
                    // Vue decodes entities in templates, so the key contains the real character.
                    $texts[] = html_entity_decode(stripcslashes($text), ENT_QUOTES | ENT_HTML5);
                }
            }
        }

        return array_values(array_unique($texts));
    }
}
