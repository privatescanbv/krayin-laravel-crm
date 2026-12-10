{{-- v-pre: labels are admin input and must not be compiled as a Vue template --}}
<option value="">Selecteer reden...</option>
@foreach (\App\Models\LostReason::options() as $code => $label)
    <option value="{{ $code }}" v-pre>{{ $label }}</option>
@endforeach
