<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InitialPresidentActivationNotification extends Notification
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
            ->subject('Activez votre compte Présidente ELITE')
            ->greeting($prenom !== '' ? "Bonjour {$prenom}," : 'Bonjour,')
            ->line('Votre compte initial de Présidente de l’association ELITE a été créé par l’administration.')
            ->line("Votre identifiant de connexion officiel pour la fonction est : {$email}.")
            ->line('Cliquez sur le lien ci-dessous pour définir votre mot de passe personnel et activer votre accès à l’espace Présidence.')
            ->action('Activer mon compte Présidente', $activationUrl)
            ->line("Ce lien d’activation est valable pendant {$expireMinutes} minutes et ne peut être utilisé qu’une seule fois.")
            ->line('Si vous n’attendiez pas cet e-mail, veuillez contacter l’administrateur système.');
    }
}
