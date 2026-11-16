<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Account Not Approved</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f1f5f9; margin: 0; padding: 0; color: #334155; }
        .wrapper { max-width: 580px; margin: 40px auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 24px rgba(15,23,42,.08); }
        .header { background: linear-gradient(135deg, #dc2626, #b91c1c); padding: 36px 32px; text-align: center; }
        .header h1 { color: #fff; margin: 0 0 6px; font-size: 22px; font-weight: 700; }
        .header p { color: rgba(255,255,255,.85); margin: 0; font-size: 14px; }
        .body { padding: 32px; }
        .greeting { font-size: 16px; margin-bottom: 16px; }
        .intro { font-size: 14px; color: #475569; margin-bottom: 20px; line-height: 1.6; }
        .reason-card { background: #fef2f2; border-radius: 10px; border-left: 4px solid #dc2626; padding: 18px 20px; margin: 20px 0; }
        .reason-card h3 { margin: 0 0 10px; font-size: 14px; font-weight: 700; color: #7f1d1d; text-transform: uppercase; letter-spacing: .5px; }
        .reason-card p { margin: 0; font-size: 14px; color: #450a0a; line-height: 1.6; white-space: pre-line; }
        .steps { background: #f8fafc; border-radius: 10px; padding: 18px 20px; margin: 20px 0; }
        .steps h3 { margin: 0 0 12px; font-size: 15px; font-weight: 700; color: #0f172a; }
        .steps ol { margin: 0; padding-left: 20px; font-size: 14px; color: #334155; line-height: 1.7; }
        .steps li { margin-bottom: 6px; }
        .cta { text-align: center; margin: 28px 0; }
        .cta a { background: linear-gradient(135deg, #1d4ed8, #2563eb); color: #fff; text-decoration: none; padding: 14px 36px; border-radius: 8px; font-weight: 700; font-size: 15px; display: inline-block; }
        .note { font-size: 13px; color: #64748b; margin-top: 20px; }
        .footer { background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 20px 32px; text-align: center; font-size: 12px; color: #94a3b8; line-height: 1.7; }
        .footer a { color: #1d4ed8; text-decoration: none; }
    </style>
</head>
<body>
@php
    $adminEmail = config('mail.from.address');
    $contactUrl = route('contact-us');
@endphp
<div class="wrapper">
    <div class="header">
        <h1>Your Account Was Not Approved</h1>
        <p>Your doctor registration needs attention</p>
    </div>
    <div class="body">
        <p class="greeting">Dear Dr. {{ $doctor['name'] ?? '' }},</p>
        <p class="intro">
            Thank you for registering with PriGina Global Telemed. Our team has reviewed your
            application, and we could not approve your doctor account at this time.
        </p>

        <div class="reason-card">
            <h3>Reason</h3>
            <p>{{ $doctor['rejectionReason'] ?? 'No reason was given.' }}</p>
        </div>

        <div class="steps">
            <h3>What you can do</h3>
            <ol>
                <li>
                    <strong>Contact our admin team</strong> by replying to this email, writing to
                    <a href="mailto:{{ $adminEmail }}">{{ $adminEmail }}</a>, or using our
                    <a href="{{ $contactUrl }}">contact page</a>.
                </li>
                <li>
                    Write from your registered email address (<strong>{{ $doctor['email'] ?? '' }}</strong>)
                    and mention the reason above, so we can find your application quickly.
                </li>
                <li>
                    Have any corrected or missing documents ready (for example your medical licence,
                    degree certificate or ID). The admin team will tell you how to send them.
                </li>
            </ol>
        </div>

        <p style="font-size:14px; color:#475569;">
            Once the issue is resolved, the admin team can review your account again. You will be
            notified as soon as it is approved.
        </p>

        <div class="cta">
            <a href="{{ $contactUrl }}">Contact the Admin Team</a>
        </div>

        <p class="note">
            You won't be able to log in as a doctor until your account is approved.
        </p>

        <p style="font-size:14px; color:#334155; margin-top:24px;">
            Warm regards,<br>
            <strong>PriGina Global Telemed Team</strong><br>
            <em>Healthcare without borders.</em>
        </p>
    </div>
    <div class="footer">
        <a href="{{ config('app.url') }}">{{ config('app.url') }}</a> &nbsp;|&nbsp;
        <a href="mailto:{{ $adminEmail }}">{{ $adminEmail }}</a><br><br>
        &copy; {{ date('Y') }} PriGina Global Telemed. All rights reserved.
    </div>
</div>
</body>
</html>
