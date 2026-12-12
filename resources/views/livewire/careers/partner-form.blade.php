@php
    $label = 'block text-sm font-semibold text-ink';
    $field = 'mt-1 block w-full rounded-md border border-border-strong bg-white px-3 py-2.5 text-ink focus:border-brand-blue focus:outline-none focus:ring-2 focus:ring-brand-blue/30';
    $fileField = 'mt-1 block w-full rounded-md border border-border-strong bg-white px-3 py-2 text-sm text-ink file:mr-3 file:rounded-md file:border-0 file:bg-surface-muted file:px-3 file:py-1.5 file:font-semibold file:text-ink';
    $error = 'mt-1 text-sm text-danger';
@endphp

<div data-partner-form>
    @if ($sent)
        <div role="status" class="rounded-lg border border-success bg-white p-6" data-partner-sent>
            <p class="text-lg font-semibold text-ink">Thank you, your application has been sent.</p>
            <p class="mt-2 text-ink">We will read it and get back to you if we would like to talk. We cannot promise a reply to every application.</p>
            <button type="button" wire:click="$set('sent', false)" class="mt-4 font-semibold text-brand-blue underline">Send another application</button>
        </div>
    @else
        <form wire:submit="submit" novalidate class="grid gap-4 sm:grid-cols-2">
            @error('form')
                <p role="alert" class="rounded-md border border-danger bg-white p-3 text-sm text-danger sm:col-span-2" data-partner-error>{{ $message }}</p>
            @enderror

            <div>
                <label for="partner-name" class="{{ $label }}">Full name</label>
                <input id="partner-name" type="text" wire:model="name" autocomplete="name" maxlength="100" required @error('name') aria-invalid="true" aria-describedby="partner-name-error" @enderror class="{{ $field }}">
                @error('name') <p id="partner-name-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="partner-email" class="{{ $label }}">Email address</label>
                <input id="partner-email" type="email" wire:model="email" autocomplete="email" maxlength="255" required @error('email') aria-invalid="true" aria-describedby="partner-email-error" @enderror class="{{ $field }}">
                @error('email') <p id="partner-email-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="partner-phone" class="{{ $label }}">Telephone number <span class="font-normal text-ink-muted">(optional)</span></label>
                <input id="partner-phone" type="tel" wire:model="phone" autocomplete="tel" maxlength="30" @error('phone') aria-invalid="true" aria-describedby="partner-phone-error" @enderror class="{{ $field }}">
                @error('phone') <p id="partner-phone-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="partner-territory" class="{{ $label }}">Country and preferred territory</label>
                <input id="partner-territory" type="text" wire:model="territory" maxlength="150" required @error('territory') aria-invalid="true" aria-describedby="partner-territory-error" @enderror class="{{ $field }}">
                @error('territory') <p id="partner-territory-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="partner-occupation" class="{{ $label }}">Current occupation</label>
                <input id="partner-occupation" type="text" wire:model="occupation" maxlength="150" required @error('occupation') aria-invalid="true" aria-describedby="partner-occupation-error" @enderror class="{{ $field }}">
                @error('occupation') <p id="partner-occupation-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="partner-networks" class="{{ $label }}">Industries and professional networks</label>
                <textarea id="partner-networks" wire:model="networks" rows="3" maxlength="2000" required @error('networks') aria-invalid="true" aria-describedby="partner-networks-error" @enderror class="{{ $field }}"></textarea>
                @error('networks') <p id="partner-networks-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="partner-experience" class="{{ $label }}">Relevant commercial experience</label>
                <textarea id="partner-experience" wire:model="experience" rows="4" maxlength="3000" required @error('experience') aria-invalid="true" aria-describedby="partner-experience-error" @enderror class="{{ $field }}"></textarea>
                @error('experience') <p id="partner-experience-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="partner-linkedin" class="{{ $label }}">LinkedIn profile <span class="font-normal text-ink-muted">(optional)</span></label>
                <input id="partner-linkedin" type="url" wire:model="linkedin" maxlength="300" placeholder="https://" @error('linkedin') aria-invalid="true" aria-describedby="partner-linkedin-error" @enderror class="{{ $field }}">
                @error('linkedin') <p id="partner-linkedin-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="partner-introduction" class="{{ $label }}">Brief introduction</label>
                <textarea id="partner-introduction" wire:model="introduction" rows="4" maxlength="3000" required @error('introduction') aria-invalid="true" aria-describedby="partner-introduction-error" @enderror class="{{ $field }}"></textarea>
                @error('introduction') <p id="partner-introduction-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="partner-cv" class="{{ $label }}">CV <span class="font-normal text-ink-muted">(optional, PDF or Word, up to 5 MB)</span></label>
                <input id="partner-cv" type="file" wire:model="cv" accept=".pdf,.doc,.docx" @error('cv') aria-invalid="true" aria-describedby="partner-cv-error" @enderror class="{{ $fileField }}">
                <p wire:loading wire:target="cv" class="mt-1 text-sm text-ink-muted">Uploading...</p>
                @error('cv') <p id="partner-cv-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label class="flex items-start gap-3 text-sm text-ink">
                    <input type="checkbox" wire:model="privacy" @error('privacy') aria-invalid="true" aria-describedby="partner-privacy-error" @enderror class="mt-0.5 size-4 shrink-0 rounded border-border-strong text-brand-teal focus:ring-brand-blue/30" data-partner-privacy>
                    <span>I have read the <a href="{{ route('privacy') }}" class="font-semibold text-brand-blue underline" target="_blank" rel="noopener">privacy policy</a> and I agree to my details being used to deal with my application.</span>
                </label>
                @error('privacy') <p id="partner-privacy-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            {{-- Honeypot: off screen and out of the tab order. People never see it. --}}
            <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                <label for="partner-website">Leave this field empty</label>
                <input id="partner-website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="sm:col-span-2">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="submit,cv">Send my application</x-ui.button>
            </div>
        </form>
    @endif
</div>
