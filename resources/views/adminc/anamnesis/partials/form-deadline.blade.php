{{--
    "Invullen vóór" bij een open formulier (#732). Verwacht $deadline = FormDeadline::viewData().
    Verlopen is alleen een signaal: de patiënt kan het formulier gewoon blijven invullen.
--}}
@if ($deadline['show_deadline'])
    @php($inputId = 'form-deadline-'.md5($deadline['deadline_url']))
    <span class="form-deadline inline-flex flex-wrap items-center gap-1.5 text-xs text-gray-600 dark:text-gray-300">
        @if ($deadline['can_edit_deadline'])
            <label for="{{ $inputId }}" class="text-xs text-gray-500 dark:text-gray-400">Invullen vóór</label>
            <input
                id="{{ $inputId }}"
                type="date"
                min="2000-01-01"
                max="2099-12-31"
                value="{{ $deadline['deadline_date'] }}"
                class="form-deadline-input inline-block w-auto rounded border border-gray-300 px-1.5 py-0.5 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-white"
                title="Uiterlijk om 23:59 op deze datum invullen. Leeg = geen deadline."
            >
            <button
                type="button"
                class="form-deadline-save rounded px-1.5 py-0.5 text-activity-note-text hover:underline"
                data-url="{{ $deadline['deadline_url'] }}"
            >
                Opslaan
            </button>
        @else
            <span class="text-gray-500 dark:text-gray-400">Invullen vóór {{ $deadline['deadline_label'] ?? 'geen deadline' }}</span>
        @endif

        @if ($deadline['is_expired'])
            <span class="rounded bg-red-100 px-1.5 py-0.5 font-medium text-red-700 dark:bg-red-900/30 dark:text-red-300" title="De uiterste invuldatum is voorbij. De patiënt kan het formulier nog steeds invullen.">
                Verlopen
            </span>
        @endif

        <span class="form-deadline-error w-full text-red-600" role="alert" hidden></span>
    </span>
@endif

@pushOnce('scripts', 'form-deadline')
<script type="module">
    const flash = (type, msg) => {
        const emitter = window.app?.config?.globalProperties?.$emitter || window.app?.$emitter;
        emitter?.emit('add-flash', { type, message: msg });
    };

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.form-deadline-save');
        if (! btn || btn.disabled) return;

        const wrapper = btn.closest('.form-deadline');
        const input = wrapper.querySelector('.form-deadline-input');
        const error = wrapper.querySelector('.form-deadline-error');

        error.hidden = true;
        error.textContent = '';

        // A half-filled date has an empty value: never send that as null, it would clear the deadline.
        if (! input.checkValidity()) {
            error.textContent = 'Vul een geldige datum in, of maak het veld helemaal leeg.';
            error.hidden = false;
            return;
        }

        btn.disabled = true;
        const originalText = btn.textContent;
        btn.textContent = 'Bezig...';

        try {
            const res = await fetch(btn.dataset.url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ deadline: input.value || null }),
            });

            const data = await res.json().catch(() => ({}));

            if (res.ok) {
                flash('success', data.message || 'Uiterste invuldatum is opgeslagen.');
                setTimeout(() => location.reload(), 400);
                return;
            }

            error.textContent = data.errors?.deadline?.[0] || data.message || 'Opslaan is mislukt.';
            error.hidden = false;
        } catch (err) {
            error.textContent = 'Opslaan is mislukt. Probeer het opnieuw.';
            error.hidden = false;
        }

        btn.disabled = false;
        btn.textContent = originalText;
    });
</script>
@endPushOnce
