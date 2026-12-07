@php $appName = config('app.name', 'OmniBalance'); @endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-apple-disable-message-reformatting">
    <title>Verify your email</title>
</head>
<body style="margin:0; padding:0; background-color:#f0fdf9; -webkit-text-size-adjust:100%;">
    <div style="display:none; max-height:0; overflow:hidden; opacity:0;">
        Confirm your email to activate your {{ $appName }} account.
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f0fdf9; padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px; width:100%; background-color:#ffffff; border-radius:20px; overflow:hidden; box-shadow:0 10px 30px -12px rgba(6,78,59,0.25); font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">

                    <tr>
                        <td style="background:linear-gradient(135deg,#10b981,#059669); padding:36px 32px; text-align:center;">
                            <table role="presentation" cellpadding="0" cellspacing="0" align="center">
                                <tr>
                                    <td style="width:64px; height:64px; background-color:rgba(255,255,255,0.18); border-radius:50%; text-align:center; vertical-align:middle; font-size:30px; line-height:64px;">
                                        🌱
                                    </td>
                                </tr>
                            </table>
                            <h1 style="margin:16px 0 0; color:#ffffff; font-size:22px; font-weight:700;">{{ $appName }}</h1>
                            <p style="margin:4px 0 0; color:#d1fae5; font-size:13px;">Your daily wellness companion</p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:36px 32px 8px;">
                            <h2 style="margin:0 0 12px; color:#064e3b; font-size:20px; font-weight:700;">Confirm your email address</h2>
                            <p style="margin:0 0 16px; color:#475569; font-size:15px; line-height:1.65;">
                                Hi {{ $user->name ?: 'there' }}, welcome to {{ $appName }}! Please confirm this is your
                                email address to activate your account and start tracking your habits, nutrition, and goals.
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:8px 32px 24px; text-align:center;">
                            <table role="presentation" cellpadding="0" cellspacing="0" align="center">
                                <tr>
                                    <td style="border-radius:14px; background:linear-gradient(135deg,#10b981,#059669);">
                                        <a href="{{ $verificationUrl }}" target="_blank" rel="noopener noreferrer"
                                           style="display:inline-block; padding:15px 40px; color:#ffffff; font-size:16px; font-weight:700; text-decoration:none; border-radius:14px;">
                                            Verify Email Address
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:0 32px 28px;">
                            <p style="margin:0 0 8px; color:#94a3b8; font-size:13px; line-height:1.6;">
                                This link expires in 60 minutes. If the button doesn't work, copy and paste this URL into your browser:
                            </p>
                            <p style="margin:0; word-break:break-all;">
                                <a href="{{ $verificationUrl }}" style="color:#059669; font-size:13px;">{{ $verificationUrl }}</a>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:20px 32px; background-color:#f8fafc; border-top:1px solid #ecfdf5;">
                            <p style="margin:0; color:#94a3b8; font-size:12px; line-height:1.6; text-align:center;">
                                If you didn't create an account with {{ $appName }}, you can safely ignore this email.<br>
                                &copy; {{ date('Y') }} {{ $appName }}. All rights reserved.
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
