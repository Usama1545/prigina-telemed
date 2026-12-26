<?php $page = 'doctor-profile-settings'; ?>
@extends('layouts.mainlayout')
@section('content')

    <!-- Page Content -->
    <div class="content doctor-content">
        <div class="container doc-container">

            <div class="row">
                <div class="col-lg-4 col-xl-3 theiaStickySidebar">

                    <!-- Profile Sidebar -->
                    @include('partials.doctor-sidebar')
                    <!-- /Profile Sidebar -->

                </div>
                <div class="col-lg-8 col-xl-9">

                    <!-- Profile Settings -->
                    <div class="dashboard-header">
                        <h3>{{ __('app.profile.title') }}</h3>
                    </div>

                    {{-- Availability (mobile only, sidebar switch is hidden below lg) --}}
                    <div class="doctor-availability-card d-lg-none">
                        <label class="form-label">
                            {{ __('app.doctor_sidebar.availability') }}
                        </label>

                        @php $isAvailable = current_user()['available'] ?? true; @endphp

                        <select class="form-select modern-select availability-select"
                            data-url="{{ route('doctor.toggle-availability') }}" data-token="{{ csrf_token() }}">
                            <option value="1" {{ $isAvailable ? 'selected' : '' }}>
                                {{ __('app.doctor_sidebar.available_now') }}</option>
                            <option value="0" {{ !$isAvailable ? 'selected' : '' }}>
                                {{ __('app.doctor_sidebar.not_available') }}</option>
                        </select>
                    </div>

                    <div class="setting-title">
                        <h5>{{ __('app.profile.photo') }}</h5>
                    </div>

                    @php
                        // After a failed validation, show what the doctor entered, not the saved values.
                        $selectedTimezone = old('timezone_select', old('timezone', current_user()['timezone'] ?? ''));
                        $workingDays = old('workingDays', $workingDays ?? []);
                        $workingHours = old('workingHours', $workingHours ?? []);
                        $breaks = old('breaks') !== null
                            ? array_values(array_filter(explode(',', old('breaks'))))
                            : $breaks ?? [];
                    @endphp

                    <form id="doctorProfileForm" action="{{ route('doctor.settings.update') }}" method="POST"
                        enctype="multipart/form-data" data-loading-form>

                        @csrf
                        @method('POST')
                        <input type="hidden" name="timezone" id="timezone" value="{{ $selectedTimezone }}">
                        <!-- Profile Image -->
                        <div class="setting-card bg-white">
                            <label for="profilePhotoInput" class="form-label mb-2" style="cursor: pointer">{{ __('app.profile.photo') }}</label>
                            <label for="profilePhotoInput" class="change-avatar img-upload mb-0" style="cursor: pointer">
                                <div class="profile-img" id="profilePhotoPreview">
                                    @if (!empty(current_user()['profilePicture']))
                                        <img src="{{ current_user()['profilePicture'] }}"
                                            alt="{{ __('app.profile.photo') }}">
                                    @else
                                        <i class="fa-solid fa-file-image"></i>
                                    @endif
                                </div>
                                <div class="upload-img">
                                    <div class="imgs-load d-flex align-items-center">
                                        <div class="change-photo">
                                            {{ __('app.profile.upload_new') }}
                                            <input type="file" id="profilePhotoInput" class="upload"
                                                accept=".jpg,.jpeg,.png,.webp"
                                                data-url="{{ route('doctor.settings.photo') }}">
                                        </div>
                                    </div>
                                    <p>{{ __('app.profile.image_limit') }}</p>
                                    <small id="profilePhotoStatus" class="d-block"></small>
                                </div>
                            </label>
                        </div>

                        <!-- Personal Details -->
                        <div class="setting-title">
                            <h5>{{ __('app.profile.personal_details') }}</h5>
                        </div>

                        <div class="setting-card bg-white">

                            <div class="row">

                                <!-- Name -->
                                <div class="col-lg-6 col-md-6">
                                    <div class="form-wrap">

                                        <label class="form-label">
                                            {{ __('app.profile.name') }} <span class="text-danger">*</span>
                                        </label>

                                        <input type="text" name="name" class="form-control"
                                            value="{{ old('name', current_user()['name'] ?? '') }}" required>

                                    </div>
                                </div>

                                <!-- Email -->
                                <div class="col-lg-6 col-md-6">
                                    <div class="form-wrap">

                                        <label class="form-label">
                                            {{ __('app.profile.email_address') }} <span class="text-danger">*</span>
                                        </label>

                                        <input type="email" name="email" class="form-control"
                                            value="{{ old('email', current_user()['email'] ?? '') }}" disabled>

                                    </div>
                                </div>

                                <!-- Phone -->
                                <div class="col-lg-12 col-md-12">
                                    <div class="form-wrap">

                                        <label class="form-label">
                                            {{ __('app.profile.phone') }} <span class="text-danger">*</span>
                                        </label>

                                        <input type="text" name="phone" class="form-control"
                                            value="{{ old('phone', current_user()['phone'] ?? '') }}" required>

                                    </div>
                                </div>

                                <div class="col-lg-12 col-md-12">
                                    <div class="form-wrap">

                                        <label class="form-label">
                                            {{ __('app.profile.bio') }}
                                        </label>

                                        @php
                                            $bioRaw = old('bio', current_user()['bio'] ?? '');
                                            $bioValues = is_array($bioRaw) ? $bioRaw : ['en' => $bioRaw];
                                            $bioLanguages = [
                                                'en' => __('app.profile.bio_lang_en'),
                                                'es' => __('app.profile.bio_lang_es'),
                                                'fr' => __('app.profile.bio_lang_fr'),
                                                'ar' => __('app.profile.bio_lang_ar'),
                                            ];
                                        @endphp

                                        <select class="form-control mb-2" id="bioLanguageSelect">
                                            @foreach ($bioLanguages as $code => $label)
                                                <option value="{{ $code }}">{{ $label }}</option>
                                            @endforeach
                                        </select>

                                        @foreach ($bioLanguages as $code => $label)
                                            <textarea name="bio[{{ $code }}]" class="form-control bio-textarea" data-lang="{{ $code }}"
                                                style="{{ $code !== 'en' ? 'display:none;' : '' }}" placeholder="{{ __('app.profile.bio_placeholder') }}">{{ $bioValues[$code] ?? '' }}</textarea>
                                        @endforeach

                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Education & License Details -->
                        <div class="setting-title">
                            <h5>{{ __('app.profile.education_license_details') }}</h5>
                        </div>

                        <div class="setting-card bg-white">

                            <div class="row">

                                <!-- Qualification -->
                                <div class="col-lg-6 col-md-6">
                                    <div class="form-wrap">

                                        <label class="form-label">
                                            {{ __('app.profile.qualification') }} <span class="text-danger">*</span>
                                        </label>

                                        <select name="qualification[]" class="form-control select2" multiple required>
                                            @foreach (getQualifications() as $qualification)
                                                <option value="{{ $qualification['name'] }}"
                                                    {{ in_array($qualification['name'], old('qualification', current_user()['qualification'] ?? [])) ? 'selected' : '' }}>
                                                    {{ $qualification['name'] }}
                                                </option>
                                            @endforeach
                                        </select>

                                    </div>
                                </div>

                                <!-- Experience -->
                                <div class="col-lg-6 col-md-6">
                                    <div class="form-wrap">

                                        <label class="form-label">
                                            {{ __('app.profile.years_experience') }}
                                            <span class="text-danger">*</span>
                                        </label>

                                        <select name="experience" class="form-control" required>

                                            <option value="">
                                                {{ __('app.profile.select_experience') }}
                                            </option>

                                            @foreach (['0-2 years', '3-5 years', '6-10 years', '11-15 years', '15+ years'] as $experience)
                                                <option value="{{ $experience }}"
                                                    {{ old('experience', current_user()['experience'] ?? '') == $experience ? 'selected' : '' }}>
                                                    {{ $experience }}
                                                </option>
                                            @endforeach

                                        </select>

                                    </div>
                                </div>

                                <!-- Specializations -->
                                <div class="col-lg-12">

                                    <div class="form-wrap">

                                        <label class="form-label">
                                            {{ __('app.profile.specializations') }}
                                            <span class="text-danger">*</span>
                                        </label>

                                        <select name="specializations[]" class="form-control select2" multiple required>

                                            @foreach ($specializations as $spec)
                                                <option value="{{ $spec['name'] }}"
                                                    {{ collect(old('specializations', current_user()['specializations'] ?? []))->contains($spec['name']) ? 'selected' : '' }}>
                                                    {{ $spec['name'] }}
                                                </option>
                                            @endforeach

                                        </select>

                                    </div>

                                </div>

                                <!-- Languages -->
                                <div class="col-lg-6">

                                    <div class="form-wrap">

                                        <label class="form-label">
                                            {{ __('app.profile.languages_spoken') }}
                                            <span class="text-danger">*</span>
                                        </label>

                                        <select name="languages[]" class="form-control select2 select2-languages" multiple
                                            required>

                                            @foreach (['English', 'Spanish', 'French', 'Arabic', 'German', 'Portuguese', 'Chinese (Mandarin)', 'Hindi', 'Japanese', 'Korean', 'Italian', 'Russian', 'Dutch', 'Turkish', 'Polish', 'Swedish', 'Norwegian', 'Danish', 'Romanian', 'Bengali', 'Urdu', 'Persian', 'Hebrew', 'Thai', 'Vietnamese', 'Indonesian', 'Malay', 'Swahili', 'Greek', 'Czech'] as $language)
                                                <option value="{{ $language }}"
                                                    {{ collect(old('languages', current_user()['languages'] ?? []))->contains($language) ? 'selected' : '' }}>
                                                    {{ $language }}
                                                </option>
                                            @endforeach

                                        </select>

                                    </div>

                                </div>

                                {{-- Countries of Practice: changed or new licences go back for admin review --}}
                                @include('partials.countries-of-practice-fields', [
                                    'entries' =>
                                        \App\Support\CountriesOfPractice::of(current_user()) ?:
                                        array_filter([
                                            \App\Support\CountriesOfPractice::fromLegacy(current_user()),
                                        ]),
                                    'documentRequired' => false,
                                    'reviewNotice' => true,
                                ])
                            </div>
                        </div>
                        <div class="setting-title">
                            <h5>{{ __('app.profile.availability_timing') }}</h5>
                        </div>

                        <div class="setting-card bg-white">
                            <small class="text-muted d-block mb-3">
                                <i class="isax isax-info-circle"></i>
                                {{ __('app.appointments.working_hours_timezone_notice') }}
                            </small>
                            <div class="row">
                                <div class="row mb-4">
                                    <div class="col-lg-6 col-md-6 ">
                                        <label class="form-label fw-semibold">
                                            {{ __('app.profile.consultation_fee') }} <span class="text-danger">*</span>
                                        </label>

                                        <div class="input-group">

                                            <span class="input-group-text">
                                                $
                                            </span>

                                            <input type="number" name="consultationFee" id="consultationFeeInput"
                                                class="form-control @error('consultationFee') is-invalid @enderror"
                                                value="{{ old('consultationFee', current_user()['consultationFee'] ?? '') }}"
                                                min="{{ \App\Http\Controllers\BookingController::MIN_CONSULTATION_FEE }}"
                                                step="1" required>

                                        </div>
                                        @error('consultationFee')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @else
                                            <small class="text-muted">{{ __('app.profile.consultation_fee_min_hint') }}</small>
                                        @enderror
                                    </div>

                                    <!-- Timezone -->
                                    <div class="col-lg-6 col-md-6">
                                        <label class="form-label fw-semibold">
                                            {{ __('app.profile.timezone') }} <span class="text-danger">*</span>
                                        </label>

                                        <select name="timezone_select" class="form-control" required>
                                            <option value="">{{ __('app.profile.select_timezone') }}</option>
                                            <!-- Americas -->
                                            <optgroup label="Americas">
                                                <option value="America/New_York"
                                                    {{ $selectedTimezone == 'America/New_York' ? 'selected' : '' }}>
                                                    {{ tz_label('America/New_York', 'Eastern Time (US & Canada)') }}
                                                </option>
                                                <option value="America/Chicago"
                                                    {{ $selectedTimezone == 'America/Chicago' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Chicago', 'Central Time (US & Canada)') }}
                                                </option>
                                                <option value="America/Denver"
                                                    {{ $selectedTimezone == 'America/Denver' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Denver', 'Mountain Time (US & Canada)') }}
                                                </option>
                                                <option value="America/Los_Angeles"
                                                    {{ $selectedTimezone == 'America/Los_Angeles' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Los_Angeles', 'Pacific Time (US & Canada)') }}
                                                </option>
                                                <option value="America/Anchorage"
                                                    {{ $selectedTimezone == 'America/Anchorage' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Anchorage', 'Alaska') }}</option>
                                                <option value="Pacific/Honolulu"
                                                    {{ $selectedTimezone == 'Pacific/Honolulu' ? 'selected' : '' }}>
                                                    {{ tz_label('Pacific/Honolulu', 'Hawaii') }}</option>
                                                <option value="America/Toronto"
                                                    {{ $selectedTimezone == 'America/Toronto' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Toronto', 'Toronto') }}</option>
                                                <option value="America/Mexico_City"
                                                    {{ $selectedTimezone == 'America/Mexico_City' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Mexico_City', 'Mexico City') }}</option>
                                                <option value="America/Bogota"
                                                    {{ $selectedTimezone == 'America/Bogota' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Bogota', 'Colombia') }}</option>
                                                <option value="America/Caracas"
                                                    {{ $selectedTimezone == 'America/Caracas' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Caracas', 'Venezuela') }}</option>
                                                <option value="America/Sao_Paulo"
                                                    {{ $selectedTimezone == 'America/Sao_Paulo' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Sao_Paulo', 'São Paulo') }}</option>
                                                <option value="America/Buenos_Aires"
                                                    {{ $selectedTimezone == 'America/Buenos_Aires' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Buenos_Aires', 'Buenos Aires') }}</option>
                                                <option value="America/Santiago"
                                                    {{ $selectedTimezone == 'America/Santiago' ? 'selected' : '' }}>
                                                    {{ tz_label('America/Santiago', 'Santiago') }}</option>
                                            </optgroup>
                                            <!-- Europe -->
                                            <optgroup label="Europe">
                                                <option value="Europe/London"
                                                    {{ $selectedTimezone == 'Europe/London' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/London', 'London (GMT/BST)') }}</option>
                                                <option value="Europe/Paris"
                                                    {{ $selectedTimezone == 'Europe/Paris' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Paris', 'Central European Time') }}</option>
                                                <option value="Europe/Berlin"
                                                    {{ $selectedTimezone == 'Europe/Berlin' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Berlin', 'Berlin') }}</option>
                                                <option value="Europe/Amsterdam"
                                                    {{ $selectedTimezone == 'Europe/Amsterdam' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Amsterdam', 'Amsterdam') }}</option>
                                                <option value="Europe/Madrid"
                                                    {{ $selectedTimezone == 'Europe/Madrid' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Madrid', 'Madrid') }}</option>
                                                <option value="Europe/Rome"
                                                    {{ $selectedTimezone == 'Europe/Rome' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Rome', 'Rome') }}</option>
                                                <option value="Europe/Vienna"
                                                    {{ $selectedTimezone == 'Europe/Vienna' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Vienna', 'Vienna') }}</option>
                                                <option value="Europe/Prague"
                                                    {{ $selectedTimezone == 'Europe/Prague' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Prague', 'Prague') }}</option>
                                                <option value="Europe/Budapest"
                                                    {{ $selectedTimezone == 'Europe/Budapest' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Budapest', 'Budapest') }}</option>
                                                <option value="Europe/Warsaw"
                                                    {{ $selectedTimezone == 'Europe/Warsaw' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Warsaw', 'Warsaw') }}</option>
                                                <option value="Europe/Stockholm"
                                                    {{ $selectedTimezone == 'Europe/Stockholm' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Stockholm', 'Stockholm') }}</option>
                                                <option value="Europe/Oslo"
                                                    {{ $selectedTimezone == 'Europe/Oslo' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Oslo', 'Oslo') }}</option>
                                                <option value="Europe/Copenhagen"
                                                    {{ $selectedTimezone == 'Europe/Copenhagen' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Copenhagen', 'Copenhagen') }}</option>
                                                <option value="Europe/Dublin"
                                                    {{ $selectedTimezone == 'Europe/Dublin' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Dublin', 'Dublin') }}</option>
                                                <option value="Europe/Lisbon"
                                                    {{ $selectedTimezone == 'Europe/Lisbon' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Lisbon', 'Lisbon') }}</option>
                                                <option value="Europe/Moscow"
                                                    {{ $selectedTimezone == 'Europe/Moscow' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Moscow', 'Moscow') }}</option>
                                                <option value="Europe/Istanbul"
                                                    {{ $selectedTimezone == 'Europe/Istanbul' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Istanbul', 'Istanbul') }}</option>
                                                <option value="Europe/Athens"
                                                    {{ $selectedTimezone == 'Europe/Athens' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Athens', 'Athens') }}</option>
                                                <option value="Europe/Helsinki"
                                                    {{ $selectedTimezone == 'Europe/Helsinki' ? 'selected' : '' }}>
                                                    {{ tz_label('Europe/Helsinki', 'Helsinki') }}</option>
                                            </optgroup>
                                            <!-- Africa -->
                                            <optgroup label="Africa">
                                                <option value="Africa/Cairo"
                                                    {{ $selectedTimezone == 'Africa/Cairo' ? 'selected' : '' }}>
                                                    {{ tz_label('Africa/Cairo', 'Cairo') }}</option>
                                                <option value="Africa/Johannesburg"
                                                    {{ $selectedTimezone == 'Africa/Johannesburg' ? 'selected' : '' }}>
                                                    {{ tz_label('Africa/Johannesburg', 'Johannesburg') }}</option>
                                                <option value="Africa/Lagos"
                                                    {{ $selectedTimezone == 'Africa/Lagos' ? 'selected' : '' }}>
                                                    {{ tz_label('Africa/Lagos', 'Lagos') }}</option>
                                                <option value="Africa/Nairobi"
                                                    {{ $selectedTimezone == 'Africa/Nairobi' ? 'selected' : '' }}>
                                                    {{ tz_label('Africa/Nairobi', 'Nairobi') }}</option>
                                                <option value="Africa/Casablanca"
                                                    {{ $selectedTimezone == 'Africa/Casablanca' ? 'selected' : '' }}>
                                                    {{ tz_label('Africa/Casablanca', 'Casablanca') }}</option>
                                            </optgroup>
                                            <!-- Middle East -->
                                            <optgroup label="Middle East">
                                                <option value="Asia/Dubai"
                                                    {{ $selectedTimezone == 'Asia/Dubai' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Dubai', 'Dubai (Gulf Standard Time)') }}</option>
                                                <option value="Asia/Baghdad"
                                                    {{ $selectedTimezone == 'Asia/Baghdad' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Baghdad', 'Baghdad') }}</option>
                                                <option value="Asia/Jerusalem"
                                                    {{ $selectedTimezone == 'Asia/Jerusalem' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Jerusalem', 'Jerusalem') }}</option>
                                                <option value="Asia/Tehran"
                                                    {{ $selectedTimezone == 'Asia/Tehran' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Tehran', 'Tehran') }}</option>
                                            </optgroup>
                                            <!-- Asia -->
                                            <optgroup label="Asia">
                                                <option value="Asia/Kolkata"
                                                    {{ $selectedTimezone == 'Asia/Kolkata' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Kolkata', 'India Standard Time') }}</option>
                                                <option value="Asia/Bangkok"
                                                    {{ $selectedTimezone == 'Asia/Bangkok' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Bangkok', 'Indochina Time') }}</option>
                                                <option value="Asia/Ho_Chi_Minh"
                                                    {{ $selectedTimezone == 'Asia/Ho_Chi_Minh' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Ho_Chi_Minh', 'Ho Chi Minh City') }}</option>
                                                <option value="Asia/Hong_Kong"
                                                    {{ $selectedTimezone == 'Asia/Hong_Kong' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Hong_Kong', 'Hong Kong') }}</option>
                                                <option value="Asia/Singapore"
                                                    {{ $selectedTimezone == 'Asia/Singapore' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Singapore', 'Singapore') }}</option>
                                                <option value="Asia/Tokyo"
                                                    {{ $selectedTimezone == 'Asia/Tokyo' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Tokyo', 'Tokyo') }}</option>
                                                <option value="Asia/Seoul"
                                                    {{ $selectedTimezone == 'Asia/Seoul' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Seoul', 'Seoul') }}</option>
                                                <option value="Asia/Shanghai"
                                                    {{ $selectedTimezone == 'Asia/Shanghai' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Shanghai', 'Shanghai') }}</option>
                                                <option value="Asia/Manila"
                                                    {{ $selectedTimezone == 'Asia/Manila' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Manila', 'Manila') }}</option>
                                                <option value="Asia/Kuala_Lumpur"
                                                    {{ $selectedTimezone == 'Asia/Kuala_Lumpur' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Kuala_Lumpur', 'Kuala Lumpur') }}</option>
                                                <option value="Asia/Karachi"
                                                    {{ $selectedTimezone == 'Asia/Karachi' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Karachi', 'Karachi') }}</option>
                                                <option value="Asia/Kathmandu"
                                                    {{ $selectedTimezone == 'Asia/Kathmandu' ? 'selected' : '' }}>
                                                    {{ tz_label('Asia/Kathmandu', 'Kathmandu') }}</option>
                                            </optgroup>
                                            <!-- Oceania -->
                                            <optgroup label="Oceania">
                                                <option value="Australia/Sydney"
                                                    {{ $selectedTimezone == 'Australia/Sydney' ? 'selected' : '' }}>
                                                    {{ tz_label('Australia/Sydney', 'Sydney') }}</option>
                                                <option value="Australia/Melbourne"
                                                    {{ $selectedTimezone == 'Australia/Melbourne' ? 'selected' : '' }}>
                                                    {{ tz_label('Australia/Melbourne', 'Melbourne') }}</option>
                                                <option value="Australia/Brisbane"
                                                    {{ $selectedTimezone == 'Australia/Brisbane' ? 'selected' : '' }}>
                                                    {{ tz_label('Australia/Brisbane', 'Brisbane') }}</option>
                                                <option value="Australia/Perth"
                                                    {{ $selectedTimezone == 'Australia/Perth' ? 'selected' : '' }}>
                                                    {{ tz_label('Australia/Perth', 'Perth') }}</option>
                                                <option value="Pacific/Auckland"
                                                    {{ $selectedTimezone == 'Pacific/Auckland' ? 'selected' : '' }}>
                                                    {{ tz_label('Pacific/Auckland', 'New Zealand') }}</option>
                                                <option value="Pacific/Fiji"
                                                    {{ $selectedTimezone == 'Pacific/Fiji' ? 'selected' : '' }}>
                                                    {{ tz_label('Pacific/Fiji', 'Fiji') }}</option>
                                            </optgroup>
                                        </select>
                                    </div>
                                </div>

                                <!-- Working Days -->
                                <div class="mb-4">
                                    <label class="form-label fw-semibold">
                                        {{ __('app.profile.working_days') }} <span class="text-danger">*</span>
                                    </label>
                                    <select name="workingDays[]" class="form-control select2" multiple required>
                                        @foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day)
                                            <option value="{{ $day }}"
                                                {{ in_array($day, $workingDays ?? []) ? 'selected' : '' }}>
                                                {{ $day }}
                                            </option>
                                        @endforeach

                                    </select>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label fw-semibold">
                                        {{ __('app.profile.appointment_duration') }} <span class="text-danger">*</span>
                                    </label>

                                    <select name="slotDuration" class="form-control" required>

                                        @foreach ([
            [
                'value' => 15,
                'label' => '15 Minutes',
            ],
            [
                'value' => 30,
                'label' => '30 Minutes',
            ],
            [
                'value' => 45,
                'label' => '45 Minutes',
            ],
            [
                'value' => 60,
                'label' => '60 Minutes',
            ],
            [
                'value' => 90,
                'label' => '90 Minutes',
            ],
            [
                'value' => 120,
                'label' => '120 Minutes',
            ],
        ] as $day)
                                            <option value="{{ $day['value'] }}"
                                                {{ $day['value'] == old('slotDuration', current_user()['slotDuration'] ?? '') ? 'selected' : '' }}>
                                                {{ $day['label'] }}
                                            </option>
                                        @endforeach


                                    </select>
                                </div>

                                <!-- Working Hours -->
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-4">
                                            <label class="form-label fw-semibold">
                                                {{ __('app.profile.start_time') }} <span class="text-danger">*</span>
                                            </label>

                                            <select name="workingHours[]" class="form-control" required>
                                                <option value="">{{ __('app.profile.select_timezone') }}</option>
                                                @php
                                                    $startTimes = [];
                                                    for ($i = 0; $i < 24; $i++) {
                                                        for ($j = 0; $j < 60; $j += 30) {
                                                            $time = sprintf('%02d:%02d', $i, $j);
                                                            $startTimes[] = $time;
                                                        }
                                                    }
                                                @endphp

                                                @foreach ($startTimes as $time)
                                                    <option value="{{ $time }}"
                                                        {{ ($workingHours[0] ?? '') == $time ? 'selected' : '' }}>
                                                        {{ date('g:i A', strtotime($time)) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="mb-4">
                                            <label class="form-label fw-semibold">
                                                {{ __('app.profile.end_time') }} <span class="text-danger">*</span>
                                            </label>

                                            <select name="workingHours[]" class="form-control" required>
                                                <option value="">{{ __('app.profile.select_timezone') }}</option>
                                                @php
                                                    $endTimes = [];
                                                    for ($i = 0; $i < 24; $i++) {
                                                        for ($j = 0; $j < 60; $j += 30) {
                                                            $time = sprintf('%02d:%02d', $i, $j);
                                                            $endTimes[] = $time;
                                                        }
                                                    }
                                                @endphp

                                                @foreach ($endTimes as $time)
                                                    <option value="{{ $time }}"
                                                        {{ ($workingHours[1] ?? '') == $time ? 'selected' : '' }}>
                                                        {{ date('g:i A', strtotime($time)) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <!-- Breaks -->
                                <div class="mb-3 d-flex align-items-center justify-content-between">

                                    <label class="form-label fw-semibold mb-0">
                                        {{ __('app.profile.break_timings') }}
                                    </label>

                                    <button type="button" class="btn btn-sm btn-primary" id="addBreakBtn">
                                        {{ __('app.profile.add_break') }}
                                    </button>

                                </div>

                                <div id="breakContainer">
                                    @if (!empty($breaks))
                                        @foreach ($breaks as $index => $break)
                                            @php
                                                $times = explode('-', $break);
                                                $startTime = $times[0] ?? '';
                                                $endTime = $times[1] ?? '';
                                            @endphp

                                            <div class="row break-row mb-3">
                                                <div class="col-md-5">
                                                    <select class="form-control break-start" name="break_start[]"
                                                        required>
                                                        <option value="">{{ __('app.profile.select_start_time') }}
                                                        </option>
                                                        @php
                                                            $timeOptions = '';
                                                            for ($i = 0; $i < 24; $i++) {
                                                                for ($j = 0; $j < 60; $j += 30) {
                                                                    $time = sprintf('%02d:%02d', $i, $j);
                                                                    $display = date('g:i A', strtotime($time));
                                                                    $selected = $startTime == $time ? 'selected' : '';
                                                                    $timeOptions .= "<option value=\"{$time}\" {$selected}>{$display}</option>";
                                                                }
                                                            }
                                                        @endphp
                                                        {!! $timeOptions !!}
                                                    </select>
                                                </div>

                                                <div class="col-md-5">
                                                    <select class="form-control break-end" name="break_end[]" required>
                                                        <option value="">{{ __('app.profile.select_end_time') }}
                                                        </option>
                                                        @php
                                                            $timeOptions = '';
                                                            for ($i = 0; $i < 24; $i++) {
                                                                for ($j = 0; $j < 60; $j += 30) {
                                                                    $time = sprintf('%02d:%02d', $i, $j);
                                                                    $display = date('g:i A', strtotime($time));
                                                                    $selected = $endTime == $time ? 'selected' : '';
                                                                    $timeOptions .= "<option value=\"{$time}\" {$selected}>{$display}</option>";
                                                                }
                                                            }
                                                        @endphp
                                                        {!! $timeOptions !!}
                                                    </select>
                                                </div>

                                                <div class="col-md-2">
                                                    <button type="button" class="btn btn-danger remove-break w-100">
                                                        {{ __('app.common.remove') }}
                                                    </button>
                                                </div>
                                            </div>
                                        @endforeach
                                    @endif
                                </div>

                                <!-- Hidden Input -->
                                <input type="hidden" name="breaks" id="breaksInput">
                            </div>
                            <div class="modal-btn text-end pb-3">

                                <a href="#" class="btn btn-gray">
                                    {{ __('app.common.cancel') }}
                                </a>

                                <button type="submit" class="btn btn-primary prime-btn">
                                    {{ __('app.profile.save_changes') }}
                                </button>

                            </div>

                        </div>

                        <div class="card">
                            <div class="card-body">
                                <div class="border-bottom pb-3 mb-3">
                                    <h5>{{ __('app.help_support.title') }}</h5>
                                </div>
                                <div class="d-flex gap-2 flex-wrap">
                                    <a href="{{ route('doctor.help-support') }}" class="btn btn-primary prime-btn">
                                        <i class="isax isax-message-question me-1"></i>
                                        {{ __('app.help_support.title') }}
                                    </a>
                                    <a href="{{ route('doctor.my-tickets') }}" class="btn btn-gray">
                                        <i class="isax isax-note-2 me-1"></i> {{ __('app.help_support.my_tickets') }}
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                    <div class="card border-danger">
                        <div class="card-body">
                            <div class="border-bottom pb-3 mb-3">
                                <h5 class="text-danger">{{ __('app.profile.delete_account') }}</h5>
                            </div>
                            <p class="text-muted">{{ __('app.profile.delete_account_notice') }}</p>
                            <form id="deleteAccountForm" action="{{ route('doctor.settings.destroy') }}"
                                method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger">
                                    {{ __('app.profile.delete_account') }}
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- /Profile Settings -->
                </div>
            </div>
        </div>
    </div>
    <style>
        body {
            background-color: #f5f7fb !important
        }

        @media (max-width: 991px) {
            .break-row {
                gap: 8px;
            }
        }

        .mb-6 {
            margin-bottom: 25px !important;
        }

        .bio-textarea {
            margin-bottom: 8px;
        }

        .select2-selection__choice {
            background-color: var(--primary) !important;
            border: 1px solid #ffffff !important;
            border-radius: 4px;
            cursor: default;
            float: left;
            margin-right: 5px;
            margin-top: 3px;
            padding: 0 5px;
        }
    </style>
    <!-- /Page Content -->
@endsection
@push('scripts')
    <script>
        $(document).ready(function() {

            // Upload the profile photo as soon as one is picked, no form submit needed.
            $('#profilePhotoInput').on('change', function() {
                const input = this;
                const file = input.files[0];
                if (!file) return;

                const $status = $('#profilePhotoStatus');
                const $preview = $('#profilePhotoPreview');
                const previousHtml = $preview.html();

                $preview.html($('<img>').attr('src', URL.createObjectURL(file)));
                $status.removeClass('text-danger text-success').addClass('text-muted')
                    .text(@json(__('app.profile.photo_uploading')));

                const formData = new FormData();
                formData.append('image', file);

                $.ajax({
                    url: $(input).data('url'),
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    success: function(res) {
                        $preview.find('img').attr('src', res.url);
                        $('.doctor-sidebar .booking-doc-img img').attr('src', res.url);
                        $status.removeClass('text-muted').addClass('text-success').text(res
                            .message);
                    },
                    error: function(xhr) {
                        $preview.html(previousHtml);
                        const errors = xhr.responseJSON?.errors?.image;
                        $status.removeClass('text-muted').addClass('text-danger')
                            .text(errors ? errors[0] : @json(__('app.profile.photo_upload_failed')));
                    },
                    complete: function() {
                        input.value = '';
                    }
                });
            });

            $('.select2').select2({
                placeholder: @json(__('app.doctor_register.select_specializations')),
                allowClear: true,
                width: '100%'
            });

            $('.select2-languages').select2({
                placeholder: @json(__('app.profile.select_languages')),
                allowClear: true,
                width: '100%'
            });

            // Update timezone from dropdown if selected, otherwise keep browser default
            document.addEventListener('change', function(e) {
                if (e.target && e.target.name === 'timezone_select' && e.target.value) {
                    document.getElementById('timezone').value = e.target.value;
                }
            });

            // Default to the browser's timezone only when none is saved or picked.
            if (!document.getElementById('timezone').value) {
                document.getElementById('timezone').value =
                    Intl.DateTimeFormat().resolvedOptions().timeZone;
            }

            // Explain the minimum fee in our words, before the form is sent.
            const feeInput = document.getElementById('consultationFeeInput');
            if (feeInput) {
                const feeMessage = @json(__('app.profile.consultation_fee_min'));
                const checkFee = function() {
                    feeInput.setCustomValidity(
                        feeInput.validity.rangeUnderflow || feeInput.validity.stepMismatch ? feeMessage : ''
                    );
                };
                feeInput.addEventListener('input', checkFee);
                checkFee();
            }
        });
    </script>
    <script>
        // Show only the bio textarea for the language currently selected
        document.getElementById('bioLanguageSelect').addEventListener('change', function() {
            const selected = this.value;
            document.querySelectorAll('.bio-textarea').forEach(function(textarea) {
                textarea.style.display = textarea.dataset.lang === selected ? 'block' : 'none';
            });
        });
    </script>
    <script>
        $(document).ready(function() {
            $('.select2').select2({
                placeholder: @json(__('app.profile.select_working_days')),
                width: '100%'
            });
        });

        // Helper function to generate time options HTML
        function generateTimeOptions(selected = '') {
            let html = '<option value="">' + @json(__('app.profile.select_time')) + '</option>';
            for (let i = 0; i < 24; i++) {
                for (let j = 0; j < 60; j += 30) {
                    const time = `${String(i).padStart(2, '0')}:${String(j).padStart(2, '0')}`;
                    const hours = i % 12 || 12;
                    const ampm = i < 12 ? 'AM' : 'PM';
                    const display = `${hours}:${String(j).padStart(2, '0')} ${ampm}`;
                    const selectedAttr = selected === time ? 'selected' : '';
                    html += `<option value="${time}" ${selectedAttr}>${display}</option>`;
                }
            }
            return html;
        }

        // Add break button handler
        document.getElementById('addBreakBtn').addEventListener('click', function() {
            const html = `
        <div class="row break-row mb-3">
            <div class="col-md-5">
                <select class="form-control break-start" required>
                    ${generateTimeOptions()}
                </select>
            </div>
            <div class="col-md-5">
                <select class="form-control break-end" required>
                    ${generateTimeOptions()}
                </select>
            </div>
            <div class="col-md-2">
                <button type="button" class="btn btn-danger remove-break w-100">
                    ${@json(__('app.common.remove'))}
                </button>
            </div>
        </div>
    `;

            document.getElementById('breakContainer').insertAdjacentHTML('beforeend', html);
        });

        // Remove break handler
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('remove-break')) {
                e.target.closest('.break-row').remove();
            }
        });

        // Form submission handler
        document.getElementById('doctorProfileForm').addEventListener('submit', function() {
            let breaks = [];

            document.querySelectorAll('.break-row').forEach(row => {
                const start = row.querySelector('.break-start').value;
                const end = row.querySelector('.break-end').value;

                if (start && end) {
                    breaks.push(`${start}-${end}`);
                }
            });

            document.getElementById('breaksInput').value = breaks.join(',');
        });

        // Delete account confirmation
        const deleteAccountForm = document.getElementById('deleteAccountForm');
        if (deleteAccountForm) {
            deleteAccountForm.addEventListener('submit', function(e) {
                if (!confirm('{{ __('app.profile.delete_account_confirm') }}')) {
                    e.preventDefault();
                }
            });
        }
    </script>
@endpush
