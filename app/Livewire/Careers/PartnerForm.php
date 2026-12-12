<?php

declare(strict_types=1);

namespace App\Livewire\Careers;

use App\Domain\Enquiries\StaffMail;
use App\Domain\Enquiries\StaffMailOutcome;
use App\Domain\Enquiries\UploadedFileAttachments;
use App\Mail\ChannelPartnerApplicationReceived;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The channel partner application on the Careers and Partnerships page: name, email, phone, country and preferred territory, current
 * occupation, industries and networks, relevant experience, LinkedIn profile, a short introduction, an optional CV and a privacy tick.
 * It validates, emails the same people as a new order (App\Domain\Enquiries\StaffMail) with the CV attached, and shows a confirmation.
 * Nothing is stored here. Spam: a hidden field, and a limit on how many applications one address can send.
 */
final class PartnerForm extends Component
{
    use WithFileUploads;

    private const int MAX_ATTEMPTS = 5;

    private const int WINDOW_SECONDS = 3600;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $territory = '';

    public string $occupation = '';

    public string $networks = '';

    public string $experience = '';

    public string $linkedin = '';

    public string $introduction = '';

    public ?TemporaryUploadedFile $cv = null;

    public bool $privacy = false;

    /** Honeypot. Hidden from people; a bot that fills every field fills this too. */
    public string $website = '';

    public bool $sent = false;

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s.]*$/'],
            'territory' => ['required', 'string', 'max:150'],
            'occupation' => ['required', 'string', 'max:150'],
            'networks' => ['required', 'string', 'min:10', 'max:2000'],
            'experience' => ['required', 'string', 'min:10', 'max:3000'],
            'linkedin' => ['nullable', 'url:https', 'max:300'],
            'introduction' => ['required', 'string', 'min:10', 'max:3000'],
            'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
            'privacy' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'full name',
            'email' => 'email address',
            'phone' => 'telephone number',
            'territory' => 'country and preferred territory',
            'occupation' => 'current occupation',
            'networks' => 'industries and professional networks',
            'experience' => 'relevant commercial experience',
            'linkedin' => 'LinkedIn profile',
            'introduction' => 'brief introduction',
            'cv' => 'CV',
            'privacy' => 'privacy box',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'privacy.accepted' => 'Please tick the box to say you have read the privacy policy.',
            'cv.mimes' => 'The CV must be a PDF or Word file (.pdf, .doc or .docx).',
            'cv.max' => 'The CV must be 5 MB or smaller.',
            'linkedin.url' => 'Enter the full address of your LinkedIn profile, starting https://.',
        ];
    }

    public function submit(): void
    {
        $this->sent = false;
        $data = $this->validate();

        // A bot filled the hidden field: look like success, send nothing.
        if ($this->website !== '') {
            $this->finish();

            return;
        }

        $key = 'channel-partner:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->addError('form', 'You have sent several applications recently. Please try again later, or email us.');

            return;
        }

        $files = UploadedFileAttachments::from([$this->cv]);

        $outcome = app(StaffMail::class)->send(fn (): ChannelPartnerApplicationReceived => new ChannelPartnerApplicationReceived(
            name: $data['name'],
            email: $data['email'],
            phone: ($data['phone'] ?? '') === '' ? null : $data['phone'],
            territory: $data['territory'],
            occupation: $data['occupation'],
            networks: $data['networks'],
            experience: $data['experience'],
            linkedin: ($data['linkedin'] ?? '') === '' ? null : $data['linkedin'],
            introduction: $data['introduction'],
            files: $files,
        ));

        if ($outcome !== StaffMailOutcome::Sent) {
            $this->addError('form', 'Sorry, we could not send your application just now. Please try again later.');

            return;
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);
        $this->finish();
    }

    private function finish(): void
    {
        $this->reset('name', 'email', 'phone', 'territory', 'occupation', 'networks', 'experience', 'linkedin', 'introduction', 'cv', 'privacy', 'website');
        $this->sent = true;
    }

    public function render(): View
    {
        return view('livewire.careers.partner-form');
    }
}
