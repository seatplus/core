<?php

use Seatplus\Web\Support\TranslatableTexts;

it('finds the literal texts', function (string $code, array $texts) {
    expect(TranslatableTexts::in($code))->toBe($texts);
})->with([
    'single quotes' => ["{{ trans('Save') }}", ['Save']],
    'double quotes' => ['trans("Save")', ['Save']],
    'template literal' => ['trans(`Save`)', ['Save']],
    'PHP helper' => ["__('Saved.')", ['Saved.']],
    'plural with replacements' => ["trans_choice(':count item|:count items', 2, { count: 2 })", [':count item|:count items']],
    'over several lines' => ["trans(\n    'Save',\n    { name },\n)", ['Save']],
    'escaped quote' => ["trans('It\\'s done')", ["It's done"]],
    'entity in an attribute' => [':title="trans(\'Delete &quot;:name&quot;?\')"', ['Delete ":name"?']],
    'other quotes and brackets' => ['trans("Don\'t (yet)")', ["Don't (yet)"]],
    'nested' => ["trans('By :name', { name: trans('Nobody') })", ['By :name', 'Nobody']],
    'twice' => ["trans('Save') + trans('Save')", ['Save']],
    'condition' => ["trans(isEdit ? 'Save' : 'Create', { name })", ['Save', 'Create']],
    'condition with strings and brackets' => ["trans(is(a, 'b') && c?.d === 'e'\n    ? 'Save'\n    : 'Create')", ['Save', 'Create']],
    'condition outside the call' => ["trans(text) + (isEdit ? 'Save' : 'Create')", []],
    'variable' => ['trans(text)', []],
    'variable in a template literal' => ['trans(`web::notifications.${toast.appearance}`)', []],
    'variable in a PHP string' => ['trans("web::access_control.{$type}")', []],
    'concatenation' => ["trans('web::wallet_journal.' + type)", []],
    'other function' => ["mytrans('Save')", []],
]);
