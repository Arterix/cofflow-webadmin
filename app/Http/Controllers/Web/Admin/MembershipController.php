<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltySetting;
use App\Models\MembershipTier;
use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\TierBenefit;
use App\Models\User;
use App\Services\LoyaltyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MembershipController extends Controller
{
    public function __construct(protected LoyaltyService $loyalty) {}

    public function index(Request $request): View
    {
        $settings = LoyaltySetting::current();
        $tab = $request->query('tab', 'members');
        $tiers = LoyaltySetting::tiers();

        $members = User::where('role', 'customer')
            ->when($request->query('q'), fn($q, $term) => $q->where(fn($w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")))
            ->withSum(['orders as pending_points' => fn($q) => $this->pendingScope($q)], 'points_base')
            ->orderByDesc('lifetime_points')
            ->orderBy('name')
            ->get();

        $transactions = PointTransaction::with(['user', 'creator'])
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        // Poin dari pesanan app yang sudah dibuat tapi belum selesai: masuk saat completed.
        $pendingOrders = $this->pendingScope(Order::query())
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'user_id', 'status', 'points_base', 'created_at']);

        $benefits = TierBenefit::orderBy('id')->get();

        // Jumlah member per tier (termasuk tanpa tier) untuk submenu Tier.
        $tierCounts = $members->countBy(fn(User $m) => $settings->tierFor((int) $m->lifetime_points)?->id ?? 0);

        $stats = [
            'members' => $members->count(),
            'pending' => (int) $this->pendingScope(Order::query())->sum('points_base'),
            'earned' => (int) PointTransaction::where('type', 'earn')->sum('points'),
        ];

        return view('admin.membership.index', compact(
            'settings',
            'tab',
            'tiers',
            'members',
            'transactions',
            'pendingOrders',
            'benefits',
            'tierCounts',
            'stats'
        ));
    }

    private function pendingScope($query)
    {
        return $query->where('order_type', 'preorder')
            ->where('points_base', '>', 0)
            ->whereNull('points_awarded_at')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('user_id');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'min_item_price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'no_tier_label' => ['required', 'string', 'max:50'],
        ]);
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['yearly_reset_enabled'] = $request->boolean('yearly_reset_enabled');

        LoyaltySetting::current()->update($data);

        return redirect()->route('admin.membership.index', ['tab' => 'settings'])->with('status', 'Pengaturan poin disimpan');
    }

    public function adjust(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isCustomer(), 404);

        $data = $request->validate([
            'points' => ['required', 'integer', 'between:-1000000,1000000'],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $this->loyalty->adjust($user, (int) $data['points'], 'Penyesuaian admin: ' . $data['reason'], $request->user());

        return back()->with('status', "Poin {$user->name} disesuaikan");
    }

    // ── Tier ────────────────────────────────────────────────

    public function storeTier(Request $request): RedirectResponse
    {
        MembershipTier::create($this->validateTier($request));

        return redirect()->route('admin.membership.index', ['tab' => 'tiers'])->with('status', 'Tier ditambahkan');
    }

    public function updateTier(Request $request, MembershipTier $tier): RedirectResponse
    {
        $tier->update($this->validateTier($request, $tier));

        return redirect()->route('admin.membership.index', ['tab' => 'tiers'])->with('status', 'Tier diperbarui');
    }

    public function destroyTier(MembershipTier $tier): RedirectResponse
    {
        $tier->delete();

        return redirect()->route('admin.membership.index', ['tab' => 'tiers'])->with('status', "Tier {$tier->name} dihapus");
    }

    private function validateTier(Request $request, ?MembershipTier $tier = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('membership_tiers', 'name')->ignore($tier)],
            'min_points' => ['required', 'integer', 'min:0', 'max:100000000', Rule::unique('membership_tiers', 'min_points')->ignore($tier)],
        ], [
            'min_points.integer' => 'Minimal poin harus berupa angka bulat.',
            'min_points.min' => 'Minimal poin tidak boleh kurang dari 0.',
            'min_points.unique' => 'Sudah ada tier lain dengan minimal poin yang sama.',
            'name.unique' => 'Nama tier sudah dipakai.',
        ]);
    }

    // ── Potongan per tier (Reward Poin) ─────────────────────

    public function updateTierDiscounts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'discounts' => ['array'],
            'discounts.*' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        foreach ($data['discounts'] ?? [] as $id => $percent) {
            MembershipTier::whereKey($id)->first()?->update(['discount_percent' => $percent]);
        }

        return redirect()->route('admin.membership.index', ['tab' => 'reward'])->with('status', 'Potongan tier disimpan');
    }

    // ── Benefit ─────────────────────────────────────────────

    public function storeBenefit(Request $request): RedirectResponse
    {
        TierBenefit::create($this->validateBenefit($request) + ['is_active' => true]);

        return redirect()->route('admin.membership.index', ['tab' => 'benefit'])->with('status', 'Benefit ditambahkan');
    }

    public function updateBenefit(Request $request, TierBenefit $benefit): RedirectResponse
    {
        $benefit->update($this->validateBenefit($request));

        return redirect()->route('admin.membership.index', ['tab' => 'benefit'])->with('status', 'Benefit diperbarui');
    }

    public function toggleBenefit(TierBenefit $benefit): RedirectResponse
    {
        $benefit->update(['is_active' => ! $benefit->is_active]);

        return redirect()->route('admin.membership.index', ['tab' => 'benefit'])->with('status', 'Status benefit diubah');
    }

    public function destroyBenefit(TierBenefit $benefit): RedirectResponse
    {
        $benefit->delete();

        return redirect()->route('admin.membership.index', ['tab' => 'benefit'])->with('status', 'Benefit dihapus');
    }

    private function validateBenefit(Request $request): array
    {
        return $request->validate([
            'membership_tier_id' => ['required', 'integer', 'exists:membership_tiers,id'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
