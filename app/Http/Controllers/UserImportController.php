<?php

namespace App\Http\Controllers;

use App\Services\UserImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserImportController extends Controller
{
    public function __construct(private UserImporter $importer) {}

    public function create(): View
    {
        return view('users.import', ['rows' => null, 'text' => '']);
    }

    /** Hiçbir şey kaydetmeden listeyi ve hataları gösterir. */
    public function preview(Request $request): View
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:1024', 'extensions:csv,txt'],
            'text' => ['nullable', 'required_without:file', 'string', 'max:200000'],
        ], ['text.required_without' => 'Listeyi yapıştır ya da bir dosya seç.']);

        $text = $this->importer->toUtf8($request->file('file')?->get() ?? $request->string('text')->toString());

        return view('users.import', ['rows' => $this->rows($text), 'text' => $text]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rows = $this->rows($request->validate(['text' => ['required', 'string', 'max:1000000']])['text']);

        // Önizlemeden sonra bir şey değişmiş olabilir, yeniden denetlenir.
        if ($rows->contains(fn ($row) => $row['errors'] !== [])) {
            throw ValidationException::withMessages(['text' => 'Listede hatalı satırlar var. Yeniden kontrol et.']);
        }

        $count = $this->importer->import($rows);

        return redirect()->route('users.index')
            ->with('status', "{$count} kullanıcı eklendi. Şifre belirleme bağlantıları e-postayla gönderildi.");
    }

    private function rows(string $text): Collection
    {
        $rows = $this->importer->parse($text);

        if ($rows->isEmpty() || $rows->count() > UserImporter::MAX_ROWS) {
            throw ValidationException::withMessages([
                'text' => $rows->isEmpty() ? 'Listede kullanıcı bulunamadı.' : 'Tek seferde en fazla '.UserImporter::MAX_ROWS.' kullanıcı eklenebilir.',
            ])->redirectTo(route('users.import'));
        }

        return $rows;
    }
}
