<x-admin::layouts>
    <!-- Page Title -->
    <x-slot:title>
        Anamnese bewerken - {{ $anamnesis->label }}
    </x-slot>

    <!-- Edit Anamnesis Form -->
    <x-admin::form
        :action="route('admin.anamnesis.update', $anamnesis->id)"
        method="PUT"
    >
        @if (request()->filled('return_url'))
            <input type="hidden" name="return_url" value="{{ request('return_url') }}" />
        @endif

        @include('adminc.components.validation-errors')
        <div class="flex flex-col gap-4">
            <div
                class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
                <div class="flex flex-col gap-2">
                    <x-adminc::anamnesis.coupled-to :anamnesis="$anamnesis" />

                    <div class="flex items-center gap-x-2.5">
                        @if (request()->filled('return_url'))
                            <a href="{{ request('return_url') }}" class="text-activity-note-text hover:underline">
                                ← Terug
                            </a>
                        @elseif ($anamnesis->order_id)
                            <a href="{{ route('admin.orders.view', $anamnesis->order_id) }}#anamnese" class="text-activity-note-text hover:underline">
                                ← Terug naar Order
                            </a>
                        @elseif ($anamnesis->sales_id)
                            <a href="{{ route('admin.sales-leads.view', $anamnesis->sales_id) }}#anamnese" class="text-activity-note-text hover:underline">
                                ← Terug naar Sales
                            </a>
                        @elseif ($anamnesis->lead_id)
                            @php($leadBack = \App\Support\LeadReference::presentation((int) $anamnesis->lead_id, '#anamnese'))
                            @if ($leadBack['url'])
                                <a href="{{ $leadBack['url'] }}" class="text-activity-note-text hover:underline">
                                    ← Terug naar Lead
                                </a>
                            @else
                                <span class="italic text-amber-800 dark:text-amber-300">{{ $leadBack['name'] }}</span>
                            @endif
                        @endif
                    </div>

                    <div class="text-xl font-bold dark:text-white">
                        Anamnese bewerken - {{ $anamnesis->label }}
                    </div>
                </div>

                <div class="flex items-center gap-x-2.5">
                    <!-- Save button for Editing Anamnesis -->
                    <div class="flex items-center gap-x-2.5">
                        <button
                            type="submit"
                            class="primary-button"
                        >
                            Opslaan
                        </button>
                    </div>
                </div>
            </div>

            <!-- Validation Errors -->
            @if ($errors->any())
                <div class="rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-800 dark:bg-red-900">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-red-800 dark:text-red-200">
                                Er zijn validatiefouten opgetreden
                            </h3>
                            <div class="mt-2 text-sm text-red-700 dark:text-red-300">
                                <ul class="list-disc pl-5 space-y-1">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Form Content -->
            <div class="flex gap-4 max-lg:flex-wrap">
                <!-- Left Panel -->
                <div class="flex flex-1 flex-col gap-4 max-lg:flex-auto">
                    <!-- Basic Information -->
                    <div class="box-shadow rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <h2 class="mb-4 text-lg font-semibold dark:text-white">Algemene informatie</h2>

                        <div class="mb-4">
                            <x-adminc::components.field
                                type="text"
                                name="name"
                                label="{{ __('admin::app.anamnesis.fields.name') }}"
                                :value="$anamnesis->name"
                                placeholder="Anamnesis naam"
                            />
                        </div>

                        <div class="mb-4">
                            <x-adminc::components.field
                                type="textarea"
                                name="description"
                                label="{{ __('admin::app.anamnesis.fields.description') }}"
                                :value="$anamnesis->description"
                                placeholder="Beschrijving"
                                rows="3"
                            />
                        </div>

                        <div class="mb-4">
                            <x-adminc::anamnesis.gvl-forms-list
                                :anamnesis="$anamnesis"
                                :defaultFormType="\App\Enums\FormType::defaultForAnamnesis($anamnesis)->value"
                                :personHasPortalAccount="!empty($anamnesis->person?->keycloak_user_id)"
                            />
                        </div>

                        <div class="mb-4">
                            <x-adminc::components.field
                                type="textarea"
                                name="comment_clinic"
                                label="{{ __('admin::app.anamnesis.fields.comment_clinic') }}"
                                :value="$anamnesis->comment_clinic"
                                placeholder="Kliniek opmerkingen"
                                rows="3"
                            />
                        </div>
                    </div>

                    <!-- Physical Information -->
                    <div class="box-shadow rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <h2 class="mb-4 text-lg font-semibold dark:text-white">Fysieke informatie</h2>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <x-adminc::components.field
                                    type="number"
                                    name="height"
                                    label="{{ __('admin::app.anamnesis.fields.height') }}"
                                    :value="$anamnesis->height"
                                    placeholder="180"
                                    onchange="updateBMI()"
                                />
                            </div>

                            <div>
                                <x-adminc::components.field
                                    type="number"
                                    name="weight"
                                    label="{{ __('admin::app.anamnesis.fields.weight') }}"
                                    :value="$anamnesis->weight"
                                    placeholder="70"
                                    onchange="updateBMI()"
                                />
                            </div>
                        </div>

                        <!-- BMI Calculator -->
                        <div id="bmi-display">
                            <x-admin::health.bmi-calculator
                                :height="$anamnesis->height"
                                :weight="$anamnesis->weight"
                                :show-label="false"
                            />
                        </div>
                    </div>

                    <!-- Contra-indicaties -->
                    <div class="box-shadow rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <h2 class="mb-4 text-lg font-semibold dark:text-white">Contra-indicaties</h2>

                        <div class="space-y-6">
                            <!-- Metalen -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="metals"
                                    label="{{ __('admin::app.anamnesis.fields.metals') }}"
                                    :value="$anamnesis->metals"
                                    rules="required"
                                    comment-field="metals"
                                />

                                <div id="metals_comment" class="mt-2" style="display: {{ $anamnesis->metals == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="metals_notes"
                                        label="{{ __('admin::app.anamnesis.fields.metals_notes') }}"
                                        :value="$anamnesis->metals_notes"
                                        placeholder="Toelichting metalen"
                                    />
                                </div>
                            </div>

                            <!-- Medicijnen -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="medications"
                                    label="{{ __('admin::app.anamnesis.fields.medications') }}"
                                    :value="$anamnesis->medications"
                                    rules="required"
                                    comment-field="medications"
                                />

                                <div id="medications_comment" class="mt-2" style="display: {{ $anamnesis->medications == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="medications_notes"
                                        label="{{ __('admin::app.anamnesis.fields.medications_notes') }}"
                                        :value="$anamnesis->medications_notes"
                                        placeholder="Toelichting medicijnen"
                                    />
                                </div>
                            </div>

                            <!-- Glaucoom -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="glaucoma"
                                    label="{{ __('admin::app.anamnesis.fields.glaucoma') }}"
                                    :value="$anamnesis->glaucoma"
                                    rules="required"
                                    comment-field="glaucoma"
                                />

                                <div id="glaucoma_comment" class="mt-2" style="display: {{ $anamnesis->glaucoma == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="glaucoma_notes"
                                        label="{{ __('admin::app.anamnesis.fields.glaucoma_notes') }}"
                                        :value="$anamnesis->glaucoma_notes"
                                        placeholder="Toelichting glaucoom"
                                    />
                                </div>
                            </div>

                            <!-- Claustrofobie -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="claustrophobia"
                                    label="{{ __('admin::app.anamnesis.fields.claustrophobia') }}"
                                    :value="$anamnesis->claustrophobia"
                                    rules="required"
                                />
                            </div>

                            <!-- Dormicum -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="dormicum"
                                    label="{{ __('admin::app.anamnesis.fields.dormicum') }}"
                                    :value="$anamnesis->dormicum"
                                    rules="required"
                                    comment-field="dormicum"
                                />

                                <div id="dormicum_comment" class="mt-2" style="display: {{ $anamnesis->dormicum === true ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="dormicum_notes"
                                        label="{{ __('admin::app.anamnesis.fields.dormicum_notes') }}"
                                        :value="$anamnesis->dormicum_notes"
                                        placeholder="Welk rustgevend middel?"
                                    />
                                </div>
                            </div>

                            <!-- Hart operatie -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="heart_surgery"
                                    label="{{ __('admin::app.anamnesis.fields.heart_surgery') }}"
                                    :value="$anamnesis->heart_surgery"
                                    rules="required"
                                    comment-field="heart_surgery"
                                />

                                <div id="heart_surgery_comment" class="mt-2" style="display: {{ $anamnesis->heart_surgery == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="heart_surgery_notes"
                                        label="{{ __('admin::app.anamnesis.fields.heart_surgery_notes') }}"
                                        :value="$anamnesis->heart_surgery_notes"
                                        placeholder="Toelichting hart operatie"
                                    />
                                </div>
                            </div>

                            <!-- Implantaat -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="implant"
                                    label="{{ __('admin::app.anamnesis.fields.implant') }}"
                                    :value="$anamnesis->implant"
                                    rules="required"
                                    comment-field="implant"
                                />

                                <div id="implant_comment" class="mt-2" style="display: {{ $anamnesis->implant == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="implant_notes"
                                        label="{{ __('admin::app.anamnesis.fields.implant_notes') }}"
                                        :value="$anamnesis->implant_notes"
                                        placeholder="Toelichting implantaat"
                                    />
                                </div>
                            </div>

                            <!-- Operaties -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="surgeries"
                                    label="{{ __('admin::app.anamnesis.fields.surgeries') }}"
                                    :value="$anamnesis->surgeries"
                                    rules="required"
                                    comment-field="surgeries"
                                />

                                <div id="surgeries_comment" class="mt-2" style="display: {{ $anamnesis->surgeries == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="surgeries_notes"
                                        label="{{ __('admin::app.anamnesis.fields.surgeries_notes') }}"
                                        :value="$anamnesis->surgeries_notes"
                                        placeholder="Toelichting operaties"
                                    />
                                </div>
                            </div>

                            <!-- Hartproblemen -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="heart_problems"
                                    label="{{ __('admin::app.anamnesis.fields.heart_problems') }}"
                                    :value="$anamnesis->heart_problems"
                                    rules="required"
                                    comment-field="heart_problems"
                                />

                                <div id="heart_problems_comment" class="mt-2" style="display: {{ $anamnesis->heart_problems == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="heart_problems_notes"
                                        label="{{ __('admin::app.anamnesis.fields.heart_problems_notes') }}"
                                        :value="$anamnesis->heart_problems_notes"
                                        placeholder="Toelichting hartklachten"
                                    />
                                </div>
                            </div>

                            <!-- Rugklachten -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="back_problems"
                                    label="{{ __('admin::app.anamnesis.fields.back_problems') }}"
                                    :value="$anamnesis->back_problems ?? true"
                                    rules="required"
                                    comment-field="back_problems"
                                    comment-on-no="true"
                                />

                                <div id="back_problems_comment" class="mt-2" style="display: {{ $anamnesis->back_problems === false ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="back_problems_notes"
                                        label="{{ __('admin::app.anamnesis.fields.back_problems_notes') }}"
                                        :value="$anamnesis->back_problems_notes"
                                        placeholder="Toelichting rugklachten"
                                    />
                                </div>
                            </div>

                            <!-- Allergie -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="allergies"
                                    label="{{ __('admin::app.anamnesis.fields.allergies') }}"
                                    :value="$anamnesis->allergies"
                                    rules="required"
                                    comment-field="allergies"
                                />

                                <div id="allergies_comment" class="mt-2" style="display: {{ $anamnesis->allergies == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="allergies_notes"
                                        label="{{ __('admin::app.anamnesis.fields.allergies_notes') }}"
                                        :value="$anamnesis->allergies_notes"
                                        placeholder="Toelichting allergie"
                                    />
                                </div>
                            </div>

                            <!-- Spijsverteringsklachten -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="digestive_problems"
                                    label="{{ __('admin::app.anamnesis.fields.digestive_problems') }}"
                                    :value="$anamnesis->digestive_problems"
                                    rules="required"
                                    comment-field="digestive_problems"
                                />

                                <div id="digestive_problems_comment" class="mt-2" style="display: {{ $anamnesis->digestive_problems == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="digestive_problems_notes"
                                        label="{{ __('admin::app.anamnesis.fields.digestive_problems_notes') }}"
                                        :value="$anamnesis->digestive_problems_notes"
                                        placeholder="Toelichting spijsvertering"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Panel -->
                <div class="flex flex-1 flex-col gap-4 max-lg:flex-auto">
                    <!-- Gezondheid & Erfelijkheden -->
                    <div class="box-shadow rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <h2 class="mb-4 text-lg font-semibold dark:text-white">Gezondheid & Erfelijkheden</h2>

                        <div class="space-y-6">
                            <!-- Hart erfelijk -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="hereditary_heart"
                                    label="{{ __('admin::app.anamnesis.fields.hereditary_heart') }}"
                                    :value="$anamnesis->hereditary_heart"
                                    rules="required"
                                    comment-field="hereditary_heart"
                                />

                                <div id="hereditary_heart_comment" class="mt-2" style="display: {{ $anamnesis->hereditary_heart == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="hereditary_heart_notes"
                                        label="{{ __('admin::app.anamnesis.fields.hereditary_heart_notes') }}"
                                        :value="$anamnesis->hereditary_heart_notes"
                                        placeholder="Toelichting hart erfelijk"
                                    />
                                </div>
                            </div>

                            <!-- Vaat erfelijk -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="hereditary_vascular"
                                    label="{{ __('admin::app.anamnesis.fields.hereditary_vascular') }}"
                                    :value="$anamnesis->hereditary_vascular"
                                    rules="required"
                                    comment-field="hereditary_vascular"
                                />

                                <div id="hereditary_vascular_comment" class="mt-2" style="display: {{ $anamnesis->hereditary_vascular == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="hereditary_vascular_notes"
                                        label="{{ __('admin::app.anamnesis.fields.hereditary_vascular_notes') }}"
                                        :value="$anamnesis->hereditary_vascular_notes"
                                        placeholder="Toelichting vaat erfelijk"
                                    />
                                </div>
                            </div>

                            <!-- Tumoren erfelijk -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="hereditary_tumors"
                                    label="{{ __('admin::app.anamnesis.fields.hereditary_tumors') }}"
                                    :value="$anamnesis->hereditary_tumors"
                                    rules="required"
                                    comment-field="hereditary_tumors"
                                />

                                <div id="hereditary_tumors_comment" class="mt-2" style="display: {{ $anamnesis->hereditary_tumors == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="hereditary_tumors_notes"
                                        label="{{ __('admin::app.anamnesis.fields.hereditary_tumors_notes') }}"
                                        :value="$anamnesis->hereditary_tumors_notes"
                                        placeholder="Toelichting tumoren erfelijk"
                                    />
                                </div>
                            </div>

                            <!-- Roken -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="smoking"
                                    label="{{ __('admin::app.anamnesis.fields.smoking') }}"
                                    :value="$anamnesis->smoking"
                                    rules="required"
                                    comment-field="smoking"
                                />

                                <div id="smoking_comment" class="mt-2" style="display: {{ $anamnesis->smoking == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="smoking_notes"
                                        label="{{ __('admin::app.anamnesis.fields.smoking_notes') }}"
                                        :value="$anamnesis->smoking_notes"
                                        placeholder="Toelichting roken"
                                    />
                                </div>
                            </div>

                            <!-- Diabetes -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="diabetes"
                                    label="{{ __('admin::app.anamnesis.fields.diabetes') }}"
                                    :value="$anamnesis->diabetes"
                                    rules="required"
                                    comment-field="diabetes"
                                />

                                <div id="diabetes_comment" class="mt-2" style="display: {{ $anamnesis->diabetes == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="diabetes_notes"
                                        label="{{ __('admin::app.anamnesis.fields.diabetes_notes') }}"
                                        :value="$anamnesis->diabetes_notes"
                                        placeholder="Toelichting diabetes"
                                    />
                                </div>
                            </div>

                            <!-- Infectieziekte (HIV/Hepatitis) -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="infectious_disease"
                                    label="{{ __('admin::app.anamnesis.fields.infectious_disease') }}"
                                    :value="$anamnesis->infectious_disease"
                                    rules="required"
                                    comment-field="infectious_disease"
                                />

                                <div id="infectious_disease_comment" class="mt-2" style="display: {{ $anamnesis->infectious_disease == 1 ? 'block' : 'none' }}">
                                    <x-adminc::components.field
                                        type="text"
                                        name="infectious_disease_notes"
                                        label="{{ __('admin::app.anamnesis.fields.infectious_disease_notes') }}"
                                        :value="$anamnesis->infectious_disease_notes"
                                        placeholder="Toelichting infectieziekte"
                                    />
                                </div>
                            </div>

                            <!-- Actief -->
                            <div class="space-y-2">
                                <x-adminc::components.yes-no
                                    name="active"
                                    label="{{ __('admin::app.anamnesis.fields.active') }}"
                                    :value="$anamnesis->active"
                                    rules="required"
                                />
                            </div>

                            <!-- Risico hartinfarct -->
                            <div class="space-y-2">
                                <x-adminc::components.field
                                    type="text"
                                    name="heart_attack_risk"
                                    label="{{ __('admin::app.anamnesis.fields.heart_attack_risk') }}"
                                    :value="$anamnesis->heart_attack_risk"
                                    placeholder="Risico hartinfarct"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </x-admin::form>

    @pushOnce('scripts')
    <script>
        function toggleCommentField(fieldName, showField) {
            const commentDiv = document.getElementById(fieldName + '_comment');
            if (commentDiv) {
                commentDiv.style.display = showField ? 'block' : 'none';
            }
        }

        function updateBMI() {
            const heightInput = document.querySelector('input[name="height"]');
            const weightInput = document.querySelector('input[name="weight"]');
            const bmiDisplay = document.getElementById('bmi-display');

            const height = parseFloat(heightInput.value);
            const weight = parseFloat(weightInput.value);

            if (height && weight) {
                // Calculate BMI
                const heightInMeters = height / 100;
                const bmi = (weight / (heightInMeters * heightInMeters)).toFixed(1);

                // Determine category and colors
                let category, bgColor, textColor, barColor;
                if (bmi < 18.5) {
                    category = 'Ondergewicht';
                    bgColor = 'bg-activity-note-bg';
                    textColor = 'text-blue-700';
                    barColor = 'bg-brand-herniapoli-main';
                } else if (bmi < 25) {
                    category = 'Normaal gewicht';
                    bgColor = 'bg-status-active-bg';
                    textColor = 'text-green-700';
                    barColor = 'bg-succes';
                } else if (bmi < 30) {
                    category = 'Overgewicht';
                    bgColor = 'bg-status-on_hold-bg';
                    textColor = 'text-yellow-700';
                    barColor = 'bg-status-on_hold-text';
                } else {
                    category = 'Obesitas';
                    bgColor = 'bg-red-50';
                    textColor = 'text-red-700';
                    barColor = 'bg-red-500';
                }

                // Calculate position (BMI scale from 15 to 40)
                const position = Math.min(Math.max((bmi - 15) / 25 * 100, 0), 100);

                // Update the BMI display
                bmiDisplay.innerHTML = `
                    <div class="mt-4 p-3 ${bgColor} rounded-lg border bg-white dark:border-gray-600 dark:bg-opacity-20">
                        <div class="flex justify-between items-center mb-2">
                            <span class="font-bold ${textColor} dark:text-white">${bmi} - ${category}</span>
                        </div>

                        <!-- BMI Visual Bar -->
                        <div class="relative">
                            <div class="w-full h-6 bg-gray-200 rounded-full overflow-hidden dark:bg-gray-700">
                                <!-- BMI scale background -->
                                <div class="h-full flex">
                                    <div class="bg-blue-300 flex-1 dark:text-activity-note-text"></div>
                                    <div class="bg-green-300 flex-1 dark:bg-green-600"></div>
                                    <div class="bg-yellow-300 flex-1 dark:bg-yellow-600"></div>
                                    <div class="bg-red-300 flex-1 dark:bg-red-600"></div>
                                </div>
                            </div>

                            <!-- BMI indicator -->
                            <div class="absolute top-0 h-6 w-1 ${barColor} rounded-full transform -translate-x-1/2"
                                 style="left: ${position}%;">
                            </div>
                        </div>

                        <!-- BMI scale labels -->
                        <div class="flex justify-between text-xs text-gray-500 mt-1 dark:text-gray-400">
                            <span>15</span>
                            <span>18.5</span>
                            <span>25</span>
                            <span>30</span>
                            <span>40</span>
                        </div>
                    </div>
                `;
            } else {
                bmiDisplay.innerHTML = '';
            }
        }

        // Initialize comment fields visibility on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Normal fields: show notes on Ja (skip inverted fields — their initial state is server-rendered)
            document.querySelectorAll('input[type="radio"][value="1"]:not([data-comment-inverted])').forEach(function(radio) {
                if (radio.checked) {
                    toggleCommentField(radio.name, true);
                }
            });
        });
    </script>
    @endPushOnce
</x-admin::layouts>
