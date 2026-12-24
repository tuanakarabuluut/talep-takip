<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /** Dosyalar herkese açık klasörde durmaz. Talebi göremeyen dosyayı da indiremez. */
    public function __invoke(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment->workRequest);

        return Storage::download($attachment->path, $attachment->name);
    }
}
