<?php

use Illuminate\Support\Facades\File;

it('documents the example plugin exactly as it is tested', function () {
    preg_match_all('/^`([^`\n]+)`:\n\n```\w+\n(.*?)^```$/ms', File::get(base_path('docs/plugins.md')), $blocks);

    $fixture = base_path('tests/Fixtures/example-plugin');
    $files = collect(File::allFiles($fixture))->mapWithKeys(fn (SplFileInfo $file) => [
        str_replace("{$fixture}/", '', $file->getPathname()) => File::get($file->getPathname()),
    ]);

    expect(array_combine($blocks[1], $blocks[2]))->toEqualCanonicalizing($files->all())
        ->and($blocks[1])->toEqualCanonicalizing($files->keys()->all());
});
