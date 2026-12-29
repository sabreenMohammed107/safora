<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\UpdateOwnPasswordRequest;
use App\Models\Client;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "My account": the company's details, branches, users and subscription, and the signed-in user's
 * name, language and password. An impersonating admin may view it but never change the client's
 * details or password.
 */
class AccountController extends Controller
{
    /**
     * "My account" (11_ClientCenter.html, account): the company, the signed-in user, the branches, the
     * users, the subscription and the attached documents. Branch and user changes open their own screens.
     */
    public function edit(Request $request, PortalSession $portal): View
    {
        $user = $request->user('client');
        $client = $user->client->load(['category', 'subscription.plan', 'documents']);
        $branches = $user->can('branches.manage')
            ? $client->branches()->withCount(['users', 'products'])->orderBy('id')->get()
            : $portal->branches()->loadCount(['users', 'products']);

        return view('portal.account.edit', [
            'user' => $user,
            'client' => $client,
            'branches' => $branches,
            'mainBranchId' => $client->branches()->orderBy('id')->value('id'),
            'users' => $user->can('users.manage') ? $client->users()->with(['branch:id,name,name_en', 'clientRole'])->orderBy('id')->get() : collect(),
            'plan' => $client->subscription?->plan,
        ]);
    }

    public function update(Request $request, PortalSession $portal): RedirectResponse
    {
        abort_if($portal->isImpersonated(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'locale' => ['required', Rule::in(array_keys(config('safora.locales')))],
        ]);

        $request->user('client')->update($data);
        $request->session()->put(SetLocale::SESSION_KEY, $data['locale']);

        return back()->with('status', __('accounts.flash.profile_saved'));
    }

    /**
     * The company logo shown on printed forms: owners upload or replace it (PNG / JPG / WEBP, 2 MB).
     */
    public function updateLogo(Request $request): RedirectResponse
    {
        $user = $request->user('client');
        abort_unless($user->isOwner(), 403);

        $request->validate(
            ['logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000']],
            attributes: ['logo' => __('portal.account.logo')],
        );

        $client = $user->client;
        $old = $client->logo_path;
        $client->update(['logo_path' => $request->file('logo')->store("clients/{$client->id}/logo", Client::LOGO_DISK)]);

        if ($old !== null) {
            Storage::disk(Client::LOGO_DISK)->delete($old);
        }

        return redirect()->route('portal.account.edit')->with('status', __('portal.account.logo_saved'));
    }

    public function destroyLogo(Request $request): RedirectResponse
    {
        $user = $request->user('client');
        abort_unless($user->isOwner(), 403);

        $client = $user->client;

        if ($client->logo_path !== null) {
            Storage::disk(Client::LOGO_DISK)->delete($client->logo_path);
            $client->update(['logo_path' => null]);
        }

        return redirect()->route('portal.account.edit')->with('status', __('portal.account.logo_removed'));
    }

    public function updatePassword(UpdateOwnPasswordRequest $request, PortalSession $portal): RedirectResponse
    {
        abort_if($portal->isImpersonated(), 403);

        $request->user('client')->assignOwnPassword($request->newPassword())->save();

        return redirect()->route('portal.home')->with('status', __('accounts.flash.password_changed'));
    }
}
