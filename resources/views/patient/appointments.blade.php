<?php $page = 'patient-appoitnments'; ?>
@extends('layouts.mainlayout')
@section('content')
    <!-- Page Content -->
    <div class="content patient-content ">
        <div class="container">

            <div class="row">

                <!-- Profile Sidebar -->
                <div class="col-lg-4 col-xl-3 theiaStickySidebar">

                    <!-- Profile Sidebar -->
                    @include('partials.patient-sidebar')
                    <!-- /Profile Sidebar -->

                </div>
                <!-- / Profile Sidebar -->

                <div class="col-lg-8 col-xl-9">
                    <div class="dashboard-header">
                        <h3>{{ __('app.appointments.title') }}</h3>

                    </div>
                    <div class="appointment-tab-head">
                        <div class="appointment-tabs">
                            <ul class="nav nav-pills inner-tab " id="pills-tab" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="pills-upcoming-tab" data-bs-toggle="pill"
                                        data-bs-target="#pills-upcoming" type="button" role="tab"
                                        aria-controls="pills-upcoming"
                                        aria-selected="false">{{ __('app.appointments.upcoming') }}<span>{{ count($appointments['upcoming']) }}</span></button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="pills-cancel-tab" data-bs-toggle="pill"
                                        data-bs-target="#pills-cancel" type="button" role="tab"
                                        aria-controls="pills-cancel"
                                        aria-selected="true">{{ __('app.common.cancelled') }}<span>{{ count($appointments['cancelled']) }}</span></button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="pills-pending-tab" data-bs-toggle="pill"
                                        data-bs-target="#pills-pending" type="button" role="tab"
                                        aria-controls="pills-pending"
                                        aria-selected="false">{{ __('app.common.pending') }}<span>{{ count($appointments['pending']) }}</span></button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="pills-complete-tab" data-bs-toggle="pill"
                                        data-bs-target="#pills-complete" type="button" role="tab"
                                        aria-controls="pills-complete"
                                        aria-selected="true">{{ __('app.common.completed') }}<span>{{ count($appointments['completed']) }}</span></button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="pills-missed-tab" data-bs-toggle="pill"
                                        data-bs-target="#pills-missed" type="button" role="tab"
                                        aria-controls="pills-missed"
                                        aria-selected="false">{{ __('app.missed.tab') }}<span>{{ count($appointments['missed']) }}</span></button>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="tab-content appointment-tab-content">

                        {{-- ── UPCOMING (confirmed) ── --}}
                        <div class="tab-pane fade show active" id="pills-upcoming" role="tabpanel"
                            aria-labelledby="pills-upcoming-tab">
                            <div class="row g-3 mt-1">
                                @forelse($appointments['upcoming'] as $appointment)
                                    @php
                                        $when = appointment_when($appointment);
                                        $apptDate = \App\Support\AppointmentTime::startUtc($appointment);
                                        $dateLabel = $when['date'];
                                        $canCancel = $apptDate && $apptDate->gt(now()->addHours(24));
                                    @endphp
                                    <div class="col-xl-4 col-lg-6 col-md-12 d-flex appointment-card"
                                        id="appointment-{{ $appointment['id'] }}"
                                        data-call-gate="appointment={{ urlencode($appointment['id']) }}">
                                        <div class="appointment-wrap appointment-grid-wrap w-100">
                                            <ul>
                                                <li>
                                                    <div
                                                        class="appointment-grid-head d-flex justify-content-between align-items-start">
                                                        <div class="patinet-information d-flex align-items-center">
                                                            <div class="rounded-circle d-flex align-items-center justify-content-center me-2 flex-shrink-0"
                                                                style="width:50px;height:50px;background:#e9f2ff;">
                                                                <i class="fa-solid fa-user-doctor"
                                                                    style="color:#0d6efd;font-size:20px;"></i>
                                                            </div>
                                                            <div class="patient-info">
                                                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                                                    <h6 class="mb-0">
                                                                        <a href="javascript:void(0);"
                                                                            class="view-appointment"
                                                                            data-id="{{ $appointment['id'] }}">
                                                                            {{ $appointment['doctorName'] ?? __('app.appointments.doctor') }}
                                                                        </a>
                                                                    </h6>
                                                                    @if (!empty($appointment['doctorId']))
                                                                        <a href="{{ route('conversation.create', ['doctor_id' => $appointment['doctorId']]) }}"
                                                                            class="btn btn-xs btn-outline-primary rounded-pill px-2 py-1"
                                                                            title="{{ __('app.appointments.chat') }}" data-spinner-link>
                                                                            <i class="isax isax-messages-25"></i>
                                                                        </a>
                                                                        <a href="{{ route('patient.appointment-video-call', $appointment['id']) }}" data-call-button
                                                                            class="btn btn-xs btn-outline-success rounded-pill px-2 py-1"
                                                                            title="{{ __('app.appointments.video_call') }}" data-spinner-link>
                                                                            <i class="fa-solid fa-video"></i>
                                                                        </a>
                                                                        <a href="{{ route('patient.appointment-audio-call', $appointment['id']) }}" data-call-button
                                                                            class="btn btn-xs btn-outline-primary rounded-pill px-2 py-1"
                                                                            title="{{ __('app.appointments.audio_call') }}" data-spinner-link>
                                                                            <i class="fa-solid fa-phone"></i>
                                                                        </a>
                                                                    @endif
                                                                </div>
                                                                {{-- Why calling is disabled, and the no-show report (see partials/call-gate) --}}
                                                                <div class="mt-1"><small class="call-gate-hint" data-call-hint></small> <span class="call-gate-report" data-call-report></span></div>
                                                                <span
                                                                    class="badge bg-success mt-2">{{ ucfirst($appointment['status'] ?? 'Confirmed') }}</span>
                                                            </div>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-2">
                                                            @if (!empty($appointment['amount']))
                                                                <h6 class="text-primary fw-bold mb-0">
                                                                    ${{ number_format($appointment['amount'], 2) }}</h6>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </li>
                                                <li class="appointment-info mb-3">
                                                    <div class="mb-2 d-flex align-items-center">
                                                        <i class="isax isax-calendar-1 me-2 text-primary"></i>
                                                        <span>{{ $dateLabel }}</span>
                                                    </div>
                                                    <div class="mb-2 d-flex align-items-center">
                                                        <i class="isax isax-clock5 me-2 text-success"></i>
                                                        <span>{{ $when['time'] ?: '--' }}</span>
                                                            <small class="text-muted ms-1" style="font-size:11px;">({{ $when['timezone'] }})</small>
                                                    </div>
                                                    @if (!empty($appointment['symptoms']))
                                                        <div class="mt-3">
                                                            <label class="fw-bold mb-1">{{ __('app.appointments.symptoms') }}</label>
                                                            <p class="mb-0 text-muted"
                                                                style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                                                                {{ $appointment['symptoms'] }}
                                                            </p>
                                                        </div>
                                                    @endif
                                                    <button type="button"
                                                        class="btn btn-sm btn-outline-info rounded px-2 mt-2 py-1 view-appointment"
                                                        data-id="{{ $appointment['id'] }}" title="{{ __('app.appointments.view_details') }}">
                                                        <i class="fa-solid fa-eye"></i> {{ __('app.appointments.documents') }}
                                                    </button>
                                                </li>

                                                <li class="appointment-action d-flex gap-2">
                                                    @if ($canCancel)
                                                        <a href="{{ route('patient.cancel-appointment', $appointment['id']) }}"
                                                            class="btn btn-outline-danger w-100">
                                                            <i class="fa-solid fa-xmark me-1"></i>{{ __('app.common.cancel') }}
                                                        </a>
                                                        <button type="button"
                                                            class="btn btn-primary w-100 reschedule-btn"
                                                            data-id="{{ $appointment['id'] }}"
                                                            data-doctor-id="{{ $appointment['doctorId'] ?? '' }}"
                                                            data-bs-toggle="modal" data-bs-target="#rescheduleModal">
                                                            <i
                                                                class="isax isax-calendar-edit me-1"></i>{{ __('app.appointments.reschedule') }}
                                                        </button>
                                                    @endif

                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                @empty
                                    <div class="col-12">
                                        <p class="text-muted text-center py-4">{{ __('app.appointments.no_upcoming') }}</p>
                                    </div>
                                @endforelse
                            </div>
                            <div class="pagination dashboard-pagination mt-3">
                                <ul>
                                    @if ($hasPrev)
                                        <li><a href="?direction=prev" class="page-link prev">{{ __('app.appointments.prev') }}</a></li>
                                    @endif
                                    @if ($hasMore && $nextCursor)
                                        <li><a href="?cursor={{ urlencode(json_encode($nextCursor)) }}&direction=next"
                                                class="page-link next">{{ __('app.appointments.next') }}</a></li>
                                    @endif
                                </ul>
                            </div>
                        </div>

                        {{-- ── MISSED (confirmed, no consultation call in time; an admin reviews it) ── --}}
                        <div class="tab-pane fade" id="pills-missed" role="tabpanel" aria-labelledby="pills-missed-tab">
                            <div class="row g-3 mt-1">
                                @forelse($appointments['missed'] as $appointment)
                                    @include('partials.missed-appointment-card', ['appointment' => $appointment, 'role' => 'patient'])
                                @empty
                                    <div class="col-12">
                                        <p class="text-muted text-center py-4">{{ __('app.missed.none') }}</p>
                                    </div>
                                @endforelse
                            </div>
                        </div>

                        {{-- ── CANCELLED ── --}}
                        <div class="tab-pane fade" id="pills-cancel" role="tabpanel" aria-labelledby="pills-cancel-tab">
                            <div class="row g-3 mt-1">
                                @forelse($appointments['cancelled'] as $appointment)
                                    @php
                                        $when = appointment_when($appointment);
                                        $dateLabel = $when['date'];
                                    @endphp
                                    <div class="col-xl-4 col-lg-6 col-md-12 d-flex appointment-card">
                                        <div class="appointment-wrap appointment-grid-wrap w-100">
                                            <ul>
                                                <li>
                                                    <div
                                                        class="appointment-grid-head d-flex justify-content-between align-items-start">
                                                        <div class="patinet-information d-flex align-items-center">
                                                            <div class="rounded-circle d-flex align-items-center justify-content-center me-2 flex-shrink-0"
                                                                style="width:50px;height:50px;background:#ffe9e9;">
                                                                <i class="fa-solid fa-user-doctor"
                                                                    style="color:#dc3545;font-size:20px;"></i>
                                                            </div>
                                                            <div class="patient-info">
                                                                <h6 class="mb-0">
                                                                    <a href="javascript:void(0);" class="view-appointment"
                                                                        data-id="{{ $appointment['id'] }}">
                                                                        {{ $appointment['doctorName'] ?? __('app.appointments.doctor') }}
                                                                    </a>
                                                                </h6>
                                                                <span class="badge bg-danger mt-2">{{ __('app.common.cancelled') }}</span>
                                                            </div>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-2">
                                                            @if (!empty($appointment['amount']))
                                                                <h6 class="text-primary fw-bold mb-0">
                                                                    ${{ number_format($appointment['amount'], 2) }}</h6>
                                                            @endif
                                                            <button type="button"
                                                                class="btn btn-xs btn-outline-info rounded-pill px-2 py-1 view-appointment"
                                                                data-id="{{ $appointment['id'] }}" title="{{ __('app.appointments.view_details') }}">
                                                                <i class="fa-solid fa-eye"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </li>
                                                <li class="appointment-info mb-3">
                                                    <div class="mb-2 d-flex align-items-center">
                                                        <i class="isax isax-calendar-1 me-2 text-primary"></i>
                                                        <span>{{ $dateLabel }}</span>
                                                    </div>
                                                    <div class="mb-2 d-flex align-items-center">
                                                        <i class="isax isax-clock5 me-2 text-muted"></i>
                                                        <span>{{ $when['time'] ?: '--' }}</span>
                                                            <small class="text-muted ms-1" style="font-size:11px;">({{ $when['timezone'] }})</small>
                                                    </div>
                                                    @if (!empty($appointment['symptoms']))
                                                        <div class="mt-3">
                                                            <label class="fw-bold mb-1">{{ __('app.appointments.symptoms') }}</label>
                                                            <p class="mb-0 text-muted"
                                                                style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                                                                {{ $appointment['symptoms'] }}
                                                            </p>
                                                        </div>
                                                    @endif
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                @empty
                                    <div class="col-12">
                                        <p class="text-muted text-center py-4">{{ __('app.appointments.no_cancelled') }}</p>
                                    </div>
                                @endforelse
                            </div>
                            <div class="pagination dashboard-pagination mt-3">
                                <ul>
                                    @if ($hasPrev)
                                        <li><a href="?direction=prev" class="page-link prev">{{ __('app.appointments.prev') }}</a></li>
                                    @endif
                                    @if ($hasMore && $nextCursor)
                                        <li><a href="?cursor={{ urlencode(json_encode($nextCursor)) }}&direction=next"
                                                class="page-link next">{{ __('app.appointments.next') }}</a></li>
                                    @endif
                                </ul>
                            </div>
                        </div>

                        {{-- ── PENDING ── --}}
                        <div class="tab-pane fade" id="pills-pending" role="tabpanel"
                            aria-labelledby="pills-pending-tab">
                            <div class="row g-3 mt-1">
                                @forelse($appointments['pending'] as $appointment)
                                    @php
                                        $when = appointment_when($appointment);
                                        $apptDate = \App\Support\AppointmentTime::startUtc($appointment);
                                        $dateLabel = $when['date'];
                                        $canCancel = $apptDate && $apptDate->gt(now()->addHours(24));
                                        $isPaid = \App\Support\AppointmentState::isPaid($appointment);
                                        $canPay = !$isPaid && $apptDate && $apptDate->gt(now()->addDays(3));
                                    @endphp
                                    <div class="col-xl-4 col-lg-6 col-md-12 d-flex appointment-card">
                                        <div class="appointment-wrap appointment-grid-wrap w-100">
                                            <ul>
                                                <li>
                                                    <div
                                                        class="appointment-grid-head d-flex justify-content-between align-items-start">
                                                        <div class="patinet-information d-flex align-items-center">
                                                            <div class="rounded-circle d-flex align-items-center justify-content-center me-2 flex-shrink-0"
                                                                style="width:50px;height:50px;background:#fff3e0;">
                                                                <i class="fa-solid fa-user-doctor"
                                                                    style="color:#ff7420;font-size:20px;"></i>
                                                            </div>
                                                            <div class="patient-info">
                                                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                                                    <h6 class="mb-0">
                                                                        <a href="javascript:void(0);"
                                                                            class="view-appointment"
                                                                            data-id="{{ $appointment['id'] }}">
                                                                            {{ $appointment['doctorName'] ?? __('app.appointments.doctor') }}
                                                                        </a>
                                                                    </h6>
                                                                    @if ($isPaid && !empty($appointment['doctorId']))
                                                                        <a href="{{ route('conversation.create', ['doctor_id' => $appointment['doctorId']]) }}"
                                                                            class="btn btn-xs btn-outline-primary rounded-pill px-2 py-1"
                                                                            title="{{ __('app.appointments.chat') }}" data-spinner-link>
                                                                            <i class="isax isax-messages-25"></i>
                                                                        </a>
                                                                    @endif
                                                                </div>
                                                                @if ($isPaid)
                                                                    <span
                                                                        class="badge bg-warning text-dark mt-2">{{ __('app.common.pending') }}</span>
                                                                @else
                                                                    <span class="badge bg-danger mt-2">
                                                                        <i class="fa-solid fa-circle-exclamation me-1"></i>
                                                                        {{ __('app.appointments.not_paid') }}
                                                                    </span>
                                                                @endif
                                                            </div>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-2">
                                                            @if (!empty($appointment['amount']))
                                                                <h6 class="text-primary fw-bold mb-0">
                                                                    ${{ number_format($appointment['amount'], 2) }}</h6>
                                                            @endif
                                                            <button type="button"
                                                                class="btn btn-xs btn-outline-info rounded-pill px-2 py-1 view-appointment"
                                                                data-id="{{ $appointment['id'] }}" title="{{ __('app.appointments.view_details') }}">
                                                                <i class="fa-solid fa-eye"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </li>
                                                <li class="appointment-info mb-3">
                                                    <div class="mb-2 d-flex align-items-center">
                                                        <i class="isax isax-calendar-1 me-2 text-primary"></i>
                                                        <span>{{ $dateLabel }}</span>
                                                    </div>
                                                    <div class="mb-2 d-flex align-items-center">
                                                        <i class="isax isax-clock5 me-2 text-warning"></i>
                                                        <span>{{ $when['time'] ?: '--' }}</span>
                                                            <small class="text-muted ms-1" style="font-size:11px;">({{ $when['timezone'] }})</small>
                                                    </div>
                                                    @if (!empty($appointment['symptoms']))
                                                        <div class="mt-3">
                                                            <label class="fw-bold mb-1">{{ __('app.appointments.symptoms') }}</label>
                                                            <p class="mb-0 text-muted"
                                                                style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                                                                {{ $appointment['symptoms'] }}
                                                            </p>
                                                        </div>
                                                    @endif
                                                </li>
                                                <li class="appointment-action d-flex gap-2 flex-wrap">
                                                    @if ($isPaid)
                                                        @if ($canCancel)
                                                            <a href="{{ route('patient.cancel-appointment', $appointment['id']) }}"
                                                                class="btn btn-outline-danger w-100">
                                                                <i class="fa-solid fa-xmark me-1"></i>{{ __('app.common.cancel') }}
                                                            </a>
                                                        @endif
                                                    @else
                                                        @if ($canPay)
                                                            <form method="POST"
                                                                action="{{ route('patient.appointment-pay', $appointment['id']) }}"
                                                                class="flex-grow-1">
                                                                @csrf
                                                                <button type="submit" class="btn btn-success w-100">
                                                                    <i class="fa-solid fa-credit-card me-1"></i>{{ __('app.appointments.pay_confirm') }}
                                                                </button>
                                                            </form>
                                                        @endif
                                                        <form method="POST"
                                                            action="{{ route('patient.appointment-delete', $appointment['id']) }}"
                                                            onsubmit="return confirm(@js(__('app.appointments.delete_confirm')))">
                                                            @csrf
                                                            <button type="submit" class="btn btn-outline-danger">
                                                                <i class="fa-solid fa-trash me-1"></i>{{ __('app.common.delete') }}
                                                            </button>
                                                        </form>
                                                    @endif
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                @empty
                                    <div class="col-12">
                                        <p class="text-muted text-center py-4">{{ __('app.appointments.no_pending') }}</p>
                                    </div>
                                @endforelse
                            </div>
                            <div class="pagination dashboard-pagination mt-3">
                                <ul>
                                    @if ($hasPrev)
                                        <li><a href="?direction=prev" class="page-link prev">{{ __('app.appointments.prev') }}</a></li>
                                    @endif
                                    @if ($hasMore && $nextCursor)
                                        <li><a href="?cursor={{ urlencode(json_encode($nextCursor)) }}&direction=next"
                                                class="page-link next">{{ __('app.appointments.next') }}</a></li>
                                    @endif
                                </ul>
                            </div>
                        </div>

                        {{-- ── COMPLETED ── --}}
                        <div class="tab-pane fade" id="pills-complete" role="tabpanel"
                            aria-labelledby="pills-complete-tab">
                            <div class="row g-3 mt-1">
                                @forelse($appointments['completed'] as $appointment)
                                    @php
                                        $when = appointment_when($appointment);
                                        $dateLabel = $when['date'];
                                    @endphp
                                    <div class="col-xl-4 col-lg-6 col-md-12 d-flex appointment-card">
                                        <div class="appointment-wrap appointment-grid-wrap w-100">
                                            <ul>
                                                <li>
                                                    <div
                                                        class="appointment-grid-head d-flex justify-content-between align-items-start">
                                                        <div class="patinet-information d-flex align-items-center">
                                                            <div class="rounded-circle d-flex align-items-center justify-content-center me-2 flex-shrink-0"
                                                                style="width:50px;height:50px;background:#e6f9ee;">
                                                                <i class="fa-solid fa-user-doctor"
                                                                    style="color:#198754;font-size:20px;"></i>
                                                            </div>
                                                            <div class="patient-info">
                                                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                                                    <h6 class="mb-0">
                                                                        <a href="javascript:void(0);"
                                                                            class="view-appointment"
                                                                            data-id="{{ $appointment['id'] }}">
                                                                            {{ $appointment['doctorName'] ?? __('app.appointments.doctor') }}
                                                                        </a>
                                                                    </h6>
                                                                    @if (!empty($appointment['doctorId']))
                                                                        <a href="{{ route('conversation.create', ['doctor_id' => $appointment['doctorId']]) }}"
                                                                            class="btn btn-xs btn-outline-primary rounded-pill px-2 py-1"
                                                                            title="{{ __('app.appointments.chat') }}" data-spinner-link>
                                                                            <i class="isax isax-messages-25"></i>
                                                                        </a>
                                                                    @endif
                                                                </div>
                                                                <span class="badge bg-success mt-2">{{ __('app.common.completed') }}</span>
                                                            </div>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-2">
                                                            @if (!empty($appointment['amount']))
                                                                <h6 class="text-primary fw-bold mb-0">
                                                                    ${{ number_format($appointment['amount'], 2) }}</h6>
                                                            @endif
                                                            <button type="button"
                                                                class="btn btn-xs btn-outline-info rounded-pill px-2 py-1 view-appointment"
                                                                data-id="{{ $appointment['id'] }}" title="{{ __('app.appointments.view_details') }}">
                                                                <i class="fa-solid fa-eye"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </li>
                                                <li class="appointment-info mb-3">
                                                    <div class="mb-2 d-flex align-items-center">
                                                        <i class="isax isax-calendar-1 me-2 text-primary"></i>
                                                        <span>{{ $dateLabel }}</span>
                                                    </div>
                                                    <div class="mb-2 d-flex align-items-center">
                                                        <i class="isax isax-clock5 me-2 text-success"></i>
                                                        <span>{{ $when['time'] ?: '--' }}</span>
                                                            <small class="text-muted ms-1" style="font-size:11px;">({{ $when['timezone'] }})</small>
                                                    </div>
                                                    @if (!empty($appointment['symptoms']))
                                                        <div class="mt-3">
                                                            <label class="fw-bold mb-1">{{ __('app.appointments.symptoms') }}</label>
                                                            <p class="mb-0 text-muted"
                                                                style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                                                                {{ $appointment['symptoms'] }}
                                                            </p>
                                                        </div>
                                                    @endif
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                @empty
                                    <div class="col-12">
                                        <p class="text-muted text-center py-4">{{ __('app.appointments.no_completed') }}</p>
                                    </div>
                                @endforelse
                            </div>
                            <div class="pagination dashboard-pagination mt-3">
                                <ul>
                                    @if ($hasPrev)
                                        <li><a href="?direction=prev" class="page-link prev">{{ __('app.appointments.prev') }}</a></li>
                                    @endif
                                    @if ($hasMore && $nextCursor)
                                        <li><a href="?cursor={{ urlencode(json_encode($nextCursor)) }}&direction=next"
                                                class="page-link next">{{ __('app.appointments.next') }}</a></li>
                                    @endif
                                </ul>
                            </div>
                        </div>

                    </div>

                </div>
            </div>

        </div>
    </div>

    <div class="modal fade custom-modals" id="viewAppointmentModal">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">

                <!-- Header -->
                <div class="modal-header">
                    <h3 class="modal-title">{{ __('app.appointments.details') }}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="modal-body">

                    <!-- Top Info Bar -->
                    <div class="prescribe-download">
                        <h5 id="modalDate"></h5>
                        <ul>
                            <li><a href="javascript:void(0);" class="print-link"><i class="fa-solid fa-print"></i></a>
                            </li>
                        </ul>
                    </div>

                    <div class="view-prescribe-details">
                        <div class="hospital-addr">
                            <div class="invoice-logo">
                                <img src="{{ URL::asset('build/img/logo.svg') }}" alt="logo"
                                    style="max-width: 30%;">
                            </div>
                        </div>
                        <!-- Doctor + Meta -->
                        <div class="invoice-item">
                            <div class="row">

                                <!-- Doctor -->
                                <div class="col-md-6">
                                    <div class="invoice-info">
                                        <h6 class="customer-text" id="docName"></h6>
                                        <p id="docSpecialization"></p>
                                    </div>
                                </div>

                                <!-- Appointment Meta -->
                                <div class="col-md-6 text-md-end">
                                    <div class="invoice-info2">
                                        <p><span>{{ __('app.common.date') }} : </span><span id="appDate"></span></p>
                                        <p><span>{{ __('app.common.time') }} : </span><span id="appTime"></span></p>
                                        <p><span>{{ __('app.common.status') }} : </span>
                                            <span id="appStatus"></span>
                                        </p>
                                    </div>
                                </div>

                                <!-- Patient -->
                                <div class="col-md-12">
                                    <div class="patient-id mt-3">
                                        <h6>{{ __('app.appointments.patient_details') }}</h6>
                                        <div class="patient-det">
                                            <h6 id="patientName"></h6>
                                            <ul>
                                                <li><strong>{{ __('app.appointments.appointment_id') }} :</strong> <span
                                                        id="appointmentId"></span></li>
                                                <li><strong>{{ __('app.appointments.created_at_label') }} :</strong> <span
                                                        id="createdAt"></span></li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <!-- Notes Section -->
                        <div class="appointment-notes">
                            <h3>{{ __('app.appointments.appointment_note') }}</h3>
                        </div>

                        <!-- Symptoms -->
                        <div class="appoint-wrap">
                            <h5>{{ __('app.appointments.symptoms') }}</h5>
                            <p id="symptoms"></p>
                        </div>

                        <!-- Notes -->
                        <div class="appoint-wrap">
                            <h5>{{ __('app.common.notes') }}</h5>
                            <p id="notes"></p>
                        </div>

                        <!-- Documents -->
                        <div class="appoint-wrap" id="patient-modal-docs-wrap" style="display:none;">
                            <h5>{{ __('app.appointments.patient_documents') }}</h5>
                            <div id="patient-modal-docs" class="d-flex flex-wrap gap-2 mt-2"></div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Reschedule Modal --}}
    <div class="modal fade" id="rescheduleModal" tabindex="-1" aria-labelledby="rescheduleModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title" id="rescheduleModalLabel">{{ __('app.appointments.reschedule_title') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden" id="reschedule-appointment-id">
                    <input type="hidden" id="reschedule-doctor-id">
                    <input type="hidden" id="reschedule-selected-date">
                    <input type="hidden" id="reschedule-selected-slot">

                    <small class="text-muted d-block mb-3">
                        <i class="isax isax-info-circle"></i>
                        {{ __('app.appointments.timezone_notice', ['timezone' => \App\Support\AppointmentTime::timezone(current_user()['timezone'] ?? null)]) }}
                    </small>

                    <div id="reschedule-loading" class="text-center py-4 d-none">
                        <span class="spinner-border spinner-border-sm me-2"></span>{{ __('app.common.loading') }}
                    </div>

                    <div id="reschedule-empty" class="text-muted text-center py-4 d-none">
                        {{ __('app.booking.no_slots') }}
                    </div>

                    <div id="reschedule-picker" class="d-none">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">{{ __('app.appointments.new_date') }}</label>
                            <select class="form-select" id="reschedule-day-select"></select>
                        </div>

                        <label class="form-label fw-semibold">{{ __('app.booking.available_slots') }}</label>
                        <div id="reschedule-slots" class="row g-2"></div>
                    </div>

                    <div id="reschedule-error" class="alert alert-danger mt-3 d-none"></div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light"
                        data-bs-dismiss="modal">{{ __('app.common.cancel') }}</button>
                    <button type="button" class="btn btn-primary" id="reschedule-save-btn" disabled>
                        <span id="reschedule-spinner" class="spinner-border spinner-border-sm me-1 d-none"></span>
                        {{ __('app.appointments.save_changes') }}
                    </button>
                </div>

            </div>
        </div>
    </div>

    <style>
        body {
            background-color: #f5f7fb !important
        }

        .badge {
            padding: 0.75rem 0.45rem;
            font-weight: 800;
            letter-spacing: 0.7px;
            border-radius: 6px;
        }
    </style>
    <!-- /Page Content -->
@endsection
@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {

            document.querySelectorAll('.view-appointment').forEach(btn => {
                btn.addEventListener('click', async function() {
                    const id = this.dataset.id;

                    const res = await fetch(`/patient/appointment-details/${id}`);
                    const data = await res.json();

                    document.getElementById('docName').innerText = data.doctorName ?? '';
                    document.getElementById('docSpecialization').innerText = (data
                        .specializations || []).join(', ');

                    document.getElementById('patientName').innerText = data.patientName ?? '';
                    document.getElementById('appointmentId').innerText = data.id ?? '';

                    const displayDate = data.displayDate || formatDate(data.date);
                    document.getElementById('appDate').innerText = displayDate;
                    document.getElementById('modalDate').innerText = displayDate;

                    document.getElementById('appTime').innerText =
                        data.displayTime || ((data.startTime ?? '') + ' - ' + (data.endTime ?? ''));

                    document.getElementById('appStatus').innerText = data.statusLabel ?? '';

                    document.getElementById('createdAt').innerText =
                        new Date(data.createdAt).toLocaleString();

                    document.getElementById('symptoms').innerText = data.symptoms ?? '-';
                    document.getElementById('notes').innerText = data.notes ?? '-';

                    // Documents
                    const docsWrap = document.getElementById('patient-modal-docs-wrap');
                    const docsContainer = document.getElementById('patient-modal-docs');
                    docsContainer.innerHTML = '';
                    const urls = Array.isArray(data.documentUrls) ? data.documentUrls : [];
                    if (urls.length) {
                        urls.forEach(url => {
                            const isImage = /\.(jpg|jpeg|png|gif|webp)(\?|$)/i.test(
                                url);
                            const a = document.createElement('a');
                            a.href = url;
                            a.target = '_blank';
                            a.rel = 'noopener';
                            a.className = 'text-decoration-none';
                            if (isImage) {
                                a.innerHTML =
                                    `<img src="${url}" style="width:80px;height:80px;object-fit:cover;border-radius:8px;border:1px solid #dee2e6;" alt="document">`;
                            } else {
                                const ext = url.split('.').pop().split('?')[0]
                                    .toUpperCase().slice(0, 4);
                                a.innerHTML =
                                    `<div style="width:80px;height:80px;border:1px solid #dee2e6;border-radius:8px;background:#f8f9fa;display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:11px;color:#6c757d;text-align:center;padding:4px;"><i class="fa-solid fa-file-lines" style="font-size:22px;margin-bottom:4px;"></i><span>${ext}</span></div>`;
                            }
                            docsContainer.appendChild(a);
                        });
                        docsWrap.style.display = '';
                    } else {
                        docsWrap.style.display = 'none';
                    }

                    new bootstrap.Modal(document.getElementById('viewAppointmentModal')).show();
                });
            });

            function formatDate(date) {
                if (!date) return '';
                return new Date(date).toLocaleDateString(@json(app()->getLocale()), {
                    day: '2-digit',
                    month: 'short',
                    year: 'numeric'
                });
            }

            // Show inline spinner on chat / call buttons when clicked
            document.querySelectorAll(
                '.appointment-card a[data-spinner-link]'
            ).forEach(function(link) {
                link.addEventListener('click', function() {
                    this.innerHTML =
                        '<span class="spinner-border spinner-border-sm" role="status"></span>';
                    this.style.pointerEvents = 'none';
                });
            });

            // Reschedule modal: fetch the doctor's real availability and let the
            // patient pick only from open slots (instead of a free-form date/time).
            let rescheduleAvailability = [];
            const rescheduleDaySelect = document.getElementById('reschedule-day-select');
            const rescheduleSlotsEl = document.getElementById('reschedule-slots');
            const rescheduleSaveBtn = document.getElementById('reschedule-save-btn');
            const rescheduleErrorEl = document.getElementById('reschedule-error');
            const rescheduleLoadingEl = document.getElementById('reschedule-loading');
            const rescheduleEmptyEl = document.getElementById('reschedule-empty');
            const reschedulePickerEl = document.getElementById('reschedule-picker');

            function renderRescheduleSlots(index) {
                const dayData = rescheduleAvailability[index];
                rescheduleSlotsEl.innerHTML = '';
                document.getElementById('reschedule-selected-date').value = dayData ? dayData.date : '';
                document.getElementById('reschedule-selected-slot').value = '';
                rescheduleSaveBtn.disabled = true;

                if (!dayData || !dayData.slots.length) {
                    rescheduleSlotsEl.innerHTML =
                        '<div class="col-12 text-muted">{{ __('app.booking.no_slots') }}</div>';
                    return;
                }

                dayData.slots.forEach(slot => {
                    const col = document.createElement('div');
                    col.className = 'col-4';
                    // slot.utc is the exact start instant sent to the server; slot.label is it in the viewer's timezone.
                    const slotId = `reschedule_slot_${dayData.date}_${slot.time.replace(/:/g, '')}`;
                    col.innerHTML = `
                        <input class="form-check-input d-none" type="radio" name="reschedule_slot_radio"
                            value="${slot.utc}" id="${slotId}">
                        <label class="form-check-label w-100 p-2 border rounded text-center slot-label"
                            for="${slotId}" style="cursor:pointer;">${slot.label}</label>
                    `;
                    rescheduleSlotsEl.appendChild(col);
                });

                rescheduleSlotsEl.querySelectorAll('input[name="reschedule_slot_radio"]').forEach(radio => {
                    radio.addEventListener('change', function() {
                        rescheduleSlotsEl.querySelectorAll('.slot-label').forEach(label => {
                            label.classList.remove('active', 'bg-primary', 'text-white',
                                'border-primary');
                        });
                        this.nextElementSibling.classList.add('active', 'bg-primary', 'text-white',
                            'border-primary');
                        document.getElementById('reschedule-selected-slot').value = this.value;
                        rescheduleSaveBtn.disabled = false;
                    });
                });
            }

            document.addEventListener('click', function(e) {
                const btn = e.target.closest('.reschedule-btn');
                if (!btn) return;

                document.getElementById('reschedule-appointment-id').value = btn.dataset.id;
                document.getElementById('reschedule-doctor-id').value = btn.dataset.doctorId;
                rescheduleErrorEl.classList.add('d-none');
                reschedulePickerEl.classList.add('d-none');
                rescheduleEmptyEl.classList.add('d-none');
                rescheduleLoadingEl.classList.remove('d-none');
                rescheduleSaveBtn.disabled = true;

                fetch(`/doctor/${btn.dataset.doctorId}/available-slots?exclude=${btn.dataset.id}`)
                    .then(res => res.json())
                    .then(data => {
                        rescheduleLoadingEl.classList.add('d-none');

                        if (!data.success || !data.availability.length) {
                            rescheduleEmptyEl.classList.remove('d-none');
                            return;
                        }

                        rescheduleAvailability = data.availability;
                        rescheduleDaySelect.innerHTML = rescheduleAvailability.map((day, i) =>
                            `<option value="${i}">${day.day} (${day.date})</option>`
                        ).join('');

                        renderRescheduleSlots(0);
                        reschedulePickerEl.classList.remove('d-none');
                    })
                    .catch(() => {
                        rescheduleLoadingEl.classList.add('d-none');
                        rescheduleErrorEl.textContent = '{{ __('app.appointments.error_network') }}';
                        rescheduleErrorEl.classList.remove('d-none');
                    });
            });

            rescheduleDaySelect.addEventListener('change', function() {
                renderRescheduleSlots(this.value);
            });

            rescheduleSaveBtn.addEventListener('click', function() {
                const id = document.getElementById('reschedule-appointment-id').value;
                const date = document.getElementById('reschedule-selected-date').value;
                const startTime = document.getElementById('reschedule-selected-slot').value;
                const spinner = document.getElementById('reschedule-spinner');

                rescheduleErrorEl.classList.add('d-none');

                if (!date || !startTime) {
                    rescheduleErrorEl.textContent = '{{ __('app.appointments.error_fill_fields') }}';
                    rescheduleErrorEl.classList.remove('d-none');
                    return;
                }

                this.disabled = true;
                spinner.classList.remove('d-none');

                fetch(`/patient/appointment/${id}/reschedule`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                        body: JSON.stringify({
                            slot: startTime,
                        }),
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            bootstrap.Modal.getInstance(document.getElementById('rescheduleModal'))
                                .hide();
                            // Update the card's displayed date/time without full reload
                            const card = document.getElementById(`appointment-${id}`);
                            if (card) {
                                const dateSpan = card.querySelectorAll('.appointment-info span')[0];
                                const timeSpan = card.querySelectorAll('.appointment-info span')[1];
                                if (dateSpan) dateSpan.textContent = data.formattedDate;
                                if (timeSpan) timeSpan.textContent =
                                    `${data.startTime} - ${data.endTime}`;
                            }
                        } else {
                            rescheduleErrorEl.textContent = data.message ?? @json(__('app.appointments.something_wrong'));
                            rescheduleErrorEl.classList.remove('d-none');
                        }
                    })
                    .catch(() => {
                        rescheduleErrorEl.textContent = '{{ __('app.appointments.error_network') }}';
                        rescheduleErrorEl.classList.remove('d-none');
                    })
                    .finally(() => {
                        rescheduleSaveBtn.disabled = false;
                        spinner.classList.add('d-none');
                    });
            });

        });
    </script>
@endpush
