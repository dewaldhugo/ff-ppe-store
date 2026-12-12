<?php

declare(strict_types=1);

namespace App\Livewire\Careers;

use App\Domain\Enquiries\StaffMail;
use App\Domain\Enquiries\StaffMailOutcome;
use App\Domain\Enquiries\UploadedFileAttachments;
use App\Mail\CareersApplicationReceived;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The spontaneous application form on the Careers and Partnerships page: name, email, phone, a message, the CV and an optional
 * cover letter, and a privacy tick. It validates, emails the same people as a new order (App\Domain\Enquiries\StaffMail) with the
 * files attached, and shows a confirmation. Nothing is stored here: the files are only in the email. Spam: a hidden field, and a
 * limit on how many applications one address can send.
 */
final class ApplicationForm extends Component
{
    use WithFileUploads;

    private const int MAX_ATTEMPTS = 5;

    private const int WINDOW_SECONDS = 3600;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $details = '';

    public ?TemporaryUploadedFile $cv = null;

    public ?TemporaryUploadedFile $coverLetter = null;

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
            'details' => ['required', 'string', 'min:10', 'max:5000'],
            'cv' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
            'coverLetter' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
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
            'phone' => 'phone number',
            'details' => 'message',
            'cv' => 'CV',
            'coverLetter' => 'cover letter',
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
            'coverLetter.mimes' => 'The cover letter must be a PDF or Word file (.pdf, .doc or .docx).',
            'cv.max' => 'The CV must be 5 MB or smaller.',
            'coverLetter.max' => 'The cover letter must be 5 MB or smaller.',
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

        $key = 'careers-application:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->addError('form', 'You have sent several applications recently. Please try again later, or email us.');

            return;
        }

        $files = UploadedFileAttachments::from([$this->cv, $this->coverLetter]);

        $outcome = app(StaffMail::class)->send(fn (): CareersApplicationReceived => new CareersApplicationReceived(
            name: $data['name'],
            email: $data['email'],
            phone: ($data['phone'] ?? '') === '' ? null : $data['phone'],
            details: $data['details'],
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
        $this->reset('name', 'email', 'phone', 'details', 'cv', 'coverLetter', 'privacy', 'website');
        $this->sent = true;
    }

    public function render(): View
    {
        return view('livewire.careers.application-form');
    }
}
