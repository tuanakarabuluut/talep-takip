<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Uygulama içi bildirim ve e-posta. Kuyruğa girer, kullanıcı e-postanın gitmesini beklemez. */
class RequestUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public WorkRequest $request, public string $kind) {}

    /** @return list<string> */
    public function via(User $user): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toArray(User $user): array
    {
        return ['request_id' => $this->request->id, 'text' => $this->text()];
    }

    public function toMail(User $user): MailMessage
    {
        return (new MailMessage)
            ->subject($this->request->code().': '.$this->text())
            ->greeting("Merhaba {$user->name},")
            ->line($this->text())
            ->action('Talebi aç', route('requests.show', $this->request))
            ->salutation(config('app.name'));
    }

    private function text(): string
    {
        $title = "“{$this->request->title}”";

        return match ($this->kind) {
            'waiting' => "{$title} talebi onayını bekliyor.",
            'approved' => "{$title} talebin onaylandı.",
            'rejected' => "{$title} talebin reddedildi.",
            'completed' => "{$title} talebin yerine getirildi.",
            'leave_cancelled' => "{$this->request->user->name} onaylanmış izninden vazgeçti: {$title}",
            'reminder' => "{$title} talebinin onay süresi doldu.",
            'escalated' => "{$title} talebi uzun süredir onaylanmadı, senin ilgilenmen gerekiyor.",
        };
    }
}
