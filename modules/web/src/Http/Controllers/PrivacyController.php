<?php

declare(strict_types=1);

namespace Seatplus\Web\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrivacyController
{
    private const string SETTING = 'privacy';

    public function show(): Response
    {
        return Inertia::render('Privacy', [
            'operator' => $this->operator(),
            'summary' => trans('web::privacy.summary'),
            'highlights' => array_values(trans('web::privacy.highlights')),
            'sections' => array_values(trans('web::privacy.sections')),
        ]);
    }

    public function edit(): Response
    {
        $isSaved = setting(self::SETTING) !== null;
        $operator = $this->operator();

        return Inertia::render('Configuration/PrivacySettings', [
            'operator' => [...$operator, 'text' => $isSaved ? $operator['text'] : trans('web::privacy.suggested_text')],
            'is_saved' => $isSaved,
            'activeSidebarElement' => 'server.settings',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:255'],
            'text' => ['nullable', 'string', 'max:20000'],
        ]);

        setting([self::SETTING, [
            'name' => $validated['name'] ?? null,
            'contact' => $validated['contact'] ?? null,
            'text' => $validated['text'] ?? null,
        ]]);

        return back()->with('success', __('The privacy page is updated.'));
    }

    /** @return array{name: ?string, contact: ?string, text: ?string} */
    private function operator(): array
    {
        $setting = setting(self::SETTING);

        return [
            'name' => $setting->name ?? null,
            'contact' => $setting->contact ?? null,
            'text' => $setting->text ?? null,
        ];
    }
}
