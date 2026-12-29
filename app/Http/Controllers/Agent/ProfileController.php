<?php

declare(strict_types=1);

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\UpdateOwnPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The signed-in agent's own profile (name, phone, city, language) and password.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('agent.profile.edit', ['agent' => $request->user('agent')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'city' => ['nullable', 'string', 'max:255'],
            'city_en' => ['nullable', 'string', 'max:255'],
            'locale' => ['required', Rule::in(array_keys(config('safora.locales')))],
        ]);

        $request->user('agent')->update($data);
        $request->session()->put(SetLocale::SESSION_KEY, $data['locale']);

        return back()->with('status', __('accounts.flash.profile_saved'));
    }

    public function updatePassword(UpdateOwnPasswordRequest $request): RedirectResponse
    {
        $request->user('agent')->assignOwnPassword($request->newPassword())->save();

        return redirect()->route('agent.dashboard')->with('status', __('accounts.flash.password_changed'));
    }
}
