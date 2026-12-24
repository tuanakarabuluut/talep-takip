<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Hem yeni eklenen kullanıcıya hem de "şifremi unuttum" diyene gider. */
class PasswordLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token) {}

    /** @return list<string> */
    public function via(User $user): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        $hours = config('auth.passwords.users.expire') / 60;

        return (new MailMessage)
            ->subject(config('app.name').' şifreni belirle')
            ->greeting("Merhaba {$user->name},")
            ->line(config('app.name').' hesabın için aşağıdaki bağlantıdan şifre belirleyebilirsin.')
            ->action('Şifre belirle', route('password.reset', ['token' => $this->token, 'email' => $user->email]))
            ->line("Bağlantı {$hours} saat geçerli. Böyle bir istekte bulunmadıysan bu e-postayı dikkate alma.")
            ->salutation(config('app.name'));
    }
}
