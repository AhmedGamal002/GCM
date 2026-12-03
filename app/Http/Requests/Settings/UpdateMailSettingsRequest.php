<?php

namespace App\Http\Requests\Settings;

use App\Domain\Settings\Mail\MailFailure;
use App\Domain\Settings\Mail\MailHostGuard;
use Illuminate\Validation\Validator;

class UpdateMailSettingsRequest extends MailSettingsRequest
{
    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        // Settings that are about to be used must name a real, public server. (Checked again on every connection.)
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                app(MailHostGuard::class)->resolve((string) $this->input('host'));
            } catch (MailFailure $e) {
                $validator->errors()->add('host', MailFailure::message($e->reason));
            }
        });
    }
}
