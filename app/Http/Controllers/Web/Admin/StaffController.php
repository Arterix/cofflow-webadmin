<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(): View
    {
        $staff = User::whereIn('role', ['kasir', 'admin'])->orderBy('name')->get();
        return view('admin.staff.index', compact('staff'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:kasir,admin'],
        ]);
        User::create($data + ['is_active' => true]);
        return back()->with('status', 'Pegawai dibuat');
    }

    public function update(Request $request, User $staff): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => ['required', 'in:kasir,admin'],
        ]);
        $roleChanged = $data['role'] !== $staff->role;
        $staff->update($data);
        if ($roleChanged) {
            $staff->tokens()->delete();
        }
        return back()->with('status', 'Pegawai diperbarui');
    }

    public function toggle(Request $request, User $staff): RedirectResponse
    {
        if ($staff->id === $request->user()->id) {
            return back()->withErrors(['name' => 'Tidak dapat menonaktifkan akun sendiri']);
        }
        $staff->is_active = ! $staff->is_active;
        $staff->save();
        if (! $staff->is_active) {
            $staff->tokens()->delete();
        }
        return back()->with('status', 'Status pegawai diubah');
    }

    /**
     * Hapus pegawai (soft delete). Akun langsung tidak bisa login dan hilang dari daftar,
     * tetapi riwayat yang dibuatnya (pesanan, status, stok, opname, chat) tetap utuh
     * dan tetap menampilkan namanya. Email dibebaskan supaya bisa dipakai akun baru.
     */
    public function destroy(Request $request, User $staff): RedirectResponse
    {
        abort_unless(in_array($staff->role, ['kasir', 'admin'], true), 404);

        if ($staff->id === $request->user()->id) {
            return back()->withErrors(['name' => 'Tidak dapat menghapus akun sendiri']);
        }

        $name = $staff->name;

        DB::transaction(function () use ($staff) {
            $staff->tokens()->delete();

            $staff->forceFill([
                'email' => Str::limit('deleted-' . $staff->id . '-' . $staff->email, 250, ''),
                'is_active' => false,
                'fcm_token' => null,
            ])->save();

            $staff->delete();
        });

        return back()->with('status', "Pegawai {$name} dihapus");
    }
}
