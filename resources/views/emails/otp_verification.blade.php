@php
    $resolvedPortalUrl = $portalUrl ?? rtrim((string) config('app.url'), '/');
    $resolvedTtl = (int) ($ttlMinutes ?? 10);
    $isReset = ($purpose ?? 'verify_email') === 'reset_password';
    $titleText = $isReset ? 'Password Reset Verification Code' : 'Email Verification Code';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $titleText }}</title>
</head>
<body style="margin:0;padding:0;background-color:#faf8f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1c1917;-webkit-font-smoothing:antialiased;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#faf8f8;padding:28px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background-color:#ffffff;border:1px solid #e5e0e0;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#8B0000;border-bottom:3px solid #1a0505;padding:22px 28px;color:#ffffff;">
                            <div style="font-size:11px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#f5c7c7;">Western Mindanao State University</div>
                            <div style="font-size:18px;font-weight:700;line-height:1.3;margin-top:4px;color:#ffffff;">Research Ethics Office (REO)</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 12px;font-size:18px;font-weight:700;line-height:1.3;color:#1c1917;">{{ $titleText }}</h1>
                            <p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#44403c;">
                                Hello {{ $user->first_name }},
                            </p>
                            @if($isReset)
                                <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#44403c;">
                                    A password reset was requested for your WMSU REO Portal account. Enter the 6-digit verification code below to continue:
                                </p>
                            @else
                                <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#44403c;">
                                    To complete your WMSU REO Portal registration, enter the 6-digit one-time verification code below:
                                </p>
                            @endif

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px;">
                                <tr>
                                    <td align="center" style="background-color:#faf8f8;border:1px solid #e5e0e0;border-radius:6px;padding:20px 16px;">
                                        <div style="font-size:11px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:#57534e;margin-bottom:8px;">One-Time Verification Code</div>
                                        <div style="font-family:Consolas,'Courier New',monospace;font-size:32px;font-weight:700;letter-spacing:8px;color:#8B0000;line-height:1.2;">{{ $otpCode }}</div>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;">
                                <tr>
                                    <td style="background-color:#fdf2f2;border-radius:6px;padding:12px 14px;font-size:13px;line-height:1.55;color:#44403c;">
                                        <strong style="color:#1c1917;">Security Notice:</strong> This code expires in <strong>{{ $resolvedTtl }} minutes</strong>. Never share this code with anyone, including staff. If you did not request this code, you may safely ignore this email.
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0;font-size:12px;line-height:1.5;color:#78716c;">
                                Portal Address: <a href="{{ $resolvedPortalUrl }}" style="color:#8B0000;text-decoration:underline;">{{ $resolvedPortalUrl }}</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;background-color:#faf8f8;border-top:1px solid #e5e0e0;font-size:11px;line-height:1.5;color:#78716c;">
                            WMSU Research Ethics Office (Automated Security Notice). Please do not reply directly to this message.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
