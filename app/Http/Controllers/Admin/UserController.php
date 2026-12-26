<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('name', 'like', '%'.$q.'%')
                ->orWhere('email', 'like', '%'.$q.'%')))
            ->withCount(['projects', 'subscriptions'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'q'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', 'in:admin,client'],
            'status' => ['required', 'in:active,suspended'],
        ]);

        if ($user->is($request->user())) {
            return back()->with('error', 'Kamu tidak bisa mengubah role atau status akunmu sendiri.');
        }

        $losesAdmin = $user->role === 'admin' && $user->status === 'active'
            && ! ($data['role'] === 'admin' && $data['status'] === 'active');

        if ($losesAdmin && User::where('role', 'admin')->where('status', 'active')->count() <= 1) {
            return back()->with('error', 'Harus ada minimal satu admin aktif.');
        }

        $user->forceFill($data)->save();

        return back()->with('status', 'User '.$user->email.' diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Kamu tidak bisa menghapus akunmu sendiri.');
        }

        if ($user->projects()->exists() || $user->subscriptions()->exists()) {
            return back()->with('error', 'User masih memiliki project atau langganan. Hapus data tersebut lebih dulu.');
        }

        $email = $user->email;
        $user->delete();

        return back()->with('status', 'User '.$email.' dihapus.');
    }
}
