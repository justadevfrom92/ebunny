<?php

namespace App\Console\Commands;

use App\Models\EmailSuppression;
use App\Models\Signup;
use Illuminate\Support\Facades\Mail;

/** Hourly: one email to people who started signing up and stopped, with a link to pick up where they left off. */
class SignupFollowUps extends TrackedCommand
{
    protected $signature = 'et:signup-follow-ups {--user= : ID of the admin who ran it}';

    protected $description = 'Email people who didn\'t finish signing up';

    protected function work(): array
    {
        $sent = $skipped = 0;
        $hours = config('corral.signup_follow_up_hours');
        Signup::unfinished()->whereNull('followed_up_at')->whereBetween('updated_at', [now()->subDays(7), now()->subHours($hours)])
            ->orderBy('id')->each(function (Signup $s) use (&$sent, &$skipped) {
                if (EmailSuppression::has($s->email) || $s->finishedElsewhere()) {
                    $s->forceFill(['followed_up_at' => now(), 'step' => $s->finishedElsewhere() ? 'submitted' : $s->step])->saveQuietly();
                    $skipped++;

                    return;
                }
                $link = route('checkout.resume', $s->token);
                $hi = ($s->data['first_name'] ?? null) ? 'Hi '.$s->data['first_name'].', y' : 'Y';
                Mail::raw($hi.'ou started signing up for '.config('brand.name')." electricity but didn't finish. Pick up where you left off:\n\n$link\n\nQuestions? Call us at ".config('brand.phone').'.',
                    fn ($m) => $m->to($s->email)->subject('Finish signing up'));
                $s->forceFill(['followed_up_at' => now()])->saveQuietly();
                $sent++;
            });

        return ['OK', $sent ? $sent.' follow-up '.str('email')->plural($sent).' sent.'.($skipped ? ' '.$skipped.' skipped (signed up since or on the suppression list).' : '') : 'No unfinished sign-ups to follow up.'];
    }
}
