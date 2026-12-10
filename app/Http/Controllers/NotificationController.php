<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $query = $request->query('filter') === 'unread'
            ? $user->unreadNotifications()
            : $user->notifications();

        return view('notifications.index', [
            'notifications' => $query->paginate(15)->withQueryString(),
            'unreadCount' => $user->unreadNotifications()->count(),
            'filter' => $request->query('filter', 'all'),
        ]);
    }

    public function read(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return redirect($notification->data['url'] ?? route('notifications.index'));
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}
