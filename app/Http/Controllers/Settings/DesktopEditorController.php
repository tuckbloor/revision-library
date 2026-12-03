<?php

namespace App\Http\Controllers\Settings;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DesktopEditorController
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/DesktopEditor', [
            'editor' => $request->user()->getAttribute('desktop_editor') ?? 'libreoffice',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['editor' => ['required', Rule::in(['libreoffice', 'office'])]]);
        $request->user()->forceFill(['desktop_editor' => $data['editor']])->save();

        return back();
    }
}
