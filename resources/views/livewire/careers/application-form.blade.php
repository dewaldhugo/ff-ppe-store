@php
    $label = 'block text-sm font-semibold text-ink';
    $field = 'mt-1 block w-full rounded-md border border-border-strong bg-white px-3 py-2.5 text-ink focus:border-brand-blue focus:outline-none focus:ring-2 focus:ring-brand-blue/30';
    $fileField = 'mt-1 block w-full rounded-md border border-border-strong bg-white px-3 py-2 text-sm text-ink file:mr-3 file:rounded-md file:border-0 file:bg-surface-muted file:px-3 file:py-1.5 file:font-semibold file:text-ink';
    $error = 'mt-1 text-sm text-danger';
@endphp

<div data-careers-form>
    @if ($sent)
        <div role="status" class="rounded-lg border border-success bg-white p-6" data-careers-sent>
            <p class="text-lg font-semibold text-ink">Thank you, your application has been sent.</p>
            <p class="mt-2 text-ink">We will read it and be in touch if there is a role we think suits you. We cannot promise a reply to every application.</p>
            <button type="button" wire:click="$set('sent', false)" class="mt-4 font-semibold text-brand-blue underline">Send another application</button>
        </div>
    @else
        <form wire:submit="submit" novalidate class="grid gap-4 sm:grid-cols-2">
            @error('form')
                <p role="alert" class="rounded-md border border-danger bg-white p-3 text-sm text-danger sm:col-span-2" data-careers-error>{{ $message }}</p>
            @enderror

            <div>
                <label for="careers-name" class="{{ $label }}">Full name</label>
                <input id="careers-name" type="text" wire:model="name" autocomplete="name" maxlength="100" required @error('name') aria-invalid="true" aria-describedby="careers-name-error" @enderror class="{{ $field }}">
                @error('name') <p id="careers-name-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="careers-email" class="{{ $label }}">Email address</label>
                <input id="careers-email" type="email" wire:model="email" autocomplete="email" maxlength="255" required @error('email') aria-invalid="true" aria-describedby="careers-email-error" @enderror class="{{ $field }}">
                @error('email') <p id="careers-email-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="careers-phone" class="{{ $label }}">Phone number <span class="font-normal text-ink-muted">(optional)</span></label>
                <input id="careers-phone" type="tel" wire:model="phone" autocomplete="tel" maxlength="30" @error('phone') aria-invalid="true" aria-describedby="careers-phone-error" @enderror class="{{ $field }}">
                @error('phone') <p id="careers-phone-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="careers-details" class="{{ $label }}">Message</label>
                <textarea id="careers-details" wire:model="details" rows="5" maxlength="5000" required @error('details') aria-invalid="true" aria-describedby="careers-details-error" @enderror class="{{ $field }}"></textarea>
                @error('details') <p id="careers-details-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="careers-cv" class="{{ $label }}">CV <span class="font-normal text-ink-muted">(PDF or Word, up to 5 MB)</span></label>
                <input id="careers-cv" type="file" wire:model="cv" accept=".pdf,.doc,.docx" required @error('cv') aria-invalid="true" aria-describedby="careers-cv-error" @enderror class="{{ $fileField }}">
                <p wire:loading wire:target="cv" class="mt-1 text-sm text-ink-muted">Uploading...</p>
                @error('cv') <p id="careers-cv-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="careers-cover" class="{{ $label }}">Cover letter <span class="font-normal text-ink-muted">(optional, PDF or Word, up to 5 MB)</span></label>
                <input id="careers-cover" type="file" wire:model="coverLetter" accept=".pdf,.doc,.docx" @error('coverLetter') aria-invalid="true" aria-describedby="careers-cover-error" @enderror class="{{ $fileField }}">
                <p wire:loading wire:target="coverLetter" class="mt-1 text-sm text-ink-muted">Uploading...</p>
                @error('coverLetter') <p id="careers-cover-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label class="flex items-start gap-3 text-sm text-ink">
                    <input type="checkbox" wire:model="privacy" @error('privacy') aria-invalid="true" aria-describedby="careers-privacy-error" @enderror class="mt-0.5 size-4 shrink-0 rounded border-border-strong text-brand-teal focus:ring-brand-blue/30" data-careers-privacy>
                    <span>I have read the <a href="{{ route('privacy') }}" class="font-semibold text-brand-blue underline" target="_blank" rel="noopener">privacy policy</a> and I agree to my details being used to deal with my application.</span>
                </label>
                @error('privacy') <p id="careers-privacy-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            {{-- Honeypot: off screen and out of the tab order. People never see it. --}}
            <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                <label for="careers-website">Leave this field empty</label>
                <input id="careers-website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="sm:col-span-2">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="submit,cv,coverLetter">Send my application</x-ui.button>
            </div>
        </form>
    @endif
</div>
