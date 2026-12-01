{{-- The box for typing an attendance certificate's check code. Expects $label and $button. --}}
<form method="get" action="{{ route('events.certificates.form') }}" class="grid gap-2">
    <label for="certificate-code" class="font-semibold">{{ $label }}</label>
    <div class="flex flex-wrap gap-2">
        <input id="certificate-code" name="code" type="text" required maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false"
            value="{{ old('code') }}" placeholder="10 letters and numbers"
            @error('code') aria-invalid="true" aria-describedby="certificate-code-error" @enderror
            @class([
                'min-h-12 min-w-0 flex-1 basis-56 rounded-control bg-white px-4 font-semibold tracking-wider uppercase tabular-nums ring-1 placeholder:font-normal placeholder:tracking-normal placeholder:normal-case placeholder:text-brand-navy/45 focus:ring-2 focus:ring-brand-navy focus:outline-none',
                'ring-brand-line' => ! $errors->has('code'),
                'ring-2 ring-brand-crimson-strong' => $errors->has('code'),
            ])>
        <button type="submit" class="btn btn-ink min-h-12">{{ $button }}</button>
    </div>
    @error('code')
        <p id="certificate-code-error" role="alert" class="font-semibold text-brand-crimson-strong">{{ $message }}</p>
    @enderror
    <p class="text-caption01 text-brand-navy/70">Capitals, spaces and dashes don't matter.</p>
</form>
