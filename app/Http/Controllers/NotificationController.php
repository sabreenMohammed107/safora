<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The signed-in user's notifications (the bell in the top bar), for admins, agents and client users
 * alike: the same routes are registered in each area's group, so $request->user() is that area's user.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $area = $this->area($request);

        return view('notifications.index', [
            'area' => $area,
            'notifications' => $request->user()->notifications()->latest()->paginate(20),
        ]);
    }

    /**
     * Marks one notification read and follows its link.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return redirect()->to($item->data['url'] ?? route($this->area($request).'.notifications.index'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /**
     * "admin", "agent" or "portal": the route-name prefix and layout of the area the user is in.
     */
    private function area(Request $request): string
    {
        return match (true) {
            $request->routeIs('admin.*') => 'admin',
            $request->routeIs('agent.*') => 'agent',
            default => 'portal',
        };
    }
}
