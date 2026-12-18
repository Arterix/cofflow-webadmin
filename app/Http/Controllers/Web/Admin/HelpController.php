<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Models\StoreSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Isi halaman Bantuan di aplikasi customer: info toko dan FAQ. */
class HelpController extends Controller
{
    public function index(): View
    {
        return view('admin.help.index', [
            'store' => StoreSetting::current(),
            'faqs' => Faq::ordered()->get(),
        ]);
    }

    public function updateStore(Request $request): RedirectResponse
    {
        $request->merge([
            'whatsapp' => $this->normalizeWhatsapp($request->input('whatsapp')),
            'instagram' => ltrim(trim((string) $request->input('instagram')), '@') ?: null,
        ]);

        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
            'opening_hours' => ['nullable', 'string', 'max:200'],
            'whatsapp' => ['nullable', 'regex:/^[1-9][0-9]{7,14}$/'],
            'phone' => ['nullable', 'regex:/^[0-9+() -]{5,20}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'instagram' => ['nullable', 'regex:/^[A-Za-z0-9._]{1,30}$/'],
        ], [
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890.',
            'phone.regex' => 'Nomor telepon tidak valid.',
            'instagram.regex' => 'Isi Instagram dengan username saja, bukan tautan.',
        ]);

        StoreSetting::current()->fill($data)->save();

        return redirect()->route('admin.help.index')->with('status', 'Info toko disimpan');
    }

    public function storeFaq(Request $request): RedirectResponse
    {
        Faq::create($this->validateFaq($request) + [
            'sort_order' => (int) Faq::max('sort_order') + 1,
        ]);

        return redirect()->route('admin.help.index')->with('status', 'FAQ ditambahkan');
    }

    public function updateFaq(Request $request, Faq $faq): RedirectResponse
    {
        $faq->update($this->validateFaq($request) + $request->validate([
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ]));

        return redirect()->route('admin.help.index')->with('status', 'FAQ diperbarui');
    }

    public function toggleFaq(Faq $faq): RedirectResponse
    {
        $faq->update(['is_active' => ! $faq->is_active]);

        return redirect()->route('admin.help.index')
            ->with('status', $faq->is_active ? 'FAQ ditampilkan' : 'FAQ disembunyikan');
    }

    public function destroyFaq(Faq $faq): RedirectResponse
    {
        $faq->delete();

        return redirect()->route('admin.help.index')->with('status', 'FAQ dihapus');
    }

    private function validateFaq(Request $request): array
    {
        return $request->validate([
            'question' => ['required', 'string', 'max:200'],
            'answer' => ['required', 'string', 'max:2000'],
        ]);
    }

    /** "0812-3456", "+62 812 3456", dan "62812..." menjadi 62812... (aplikasi menambahkan "+" di depan). */
    private function normalizeWhatsapp(?string $value): ?string
    {
        $digits = preg_replace('/[\s().+-]+/', '', (string) $value);

        return $digits === '' ? null : preg_replace('/^0/', '62', $digits);
    }
}
