<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountActivationNotification extends Notification
{
    public function __construct(
        private readonly string $token,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontendUrl = rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/');
        $email = $notifiable instanceof Utilisateur
            ? $notifiable->getEmailForPasswordReset()
            : (string) ($notifiable->email ?? '');
        $prenom = $notifiable instanceof Utilisateur ? $notifiable->prenom : '';
        $expireMinutes = (int) config('auth.passwords.users.expire', 60);

        $activationUrl = sprintf(
            '%s/activer-compte?token=%s&email=%s',
            $frontendUrl,
            urlencode($this->token),
            urlencode($email),
        );

        return (new MailMessage)
            ->subject('Active ton compte ClubManager')
            ->greeting($prenom !== '' ? "Bonjour {$prenom}," : 'Bonjour,')
            ->line('Ta demande d’adhésion à l’association a été acceptée par le bureau.')
            ->line('Clique sur le lien ci-dessous pour définir ton mot de passe et accéder à ton espace étudiant.')
            ->action('Créer mon mot de passe', $activationUrl)
            ->line("Ce lien d’activation est valable pendant {$expireMinutes} minutes et ne peut être utilisé qu’une seule fois.")
            ->line('Si tu n’es pas à l’origine de cette demande, tu peux ignorer cet e-mail.');
    }
}
