@php
    $resolvedLoginUrl = $loginUrl ?? (rtrim((string) config('app.url'), '/') . '/login');
    $resolvedRole = $roleLabel ?? 'Portal Member';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WMSU REO Portal Account Provisioned</title>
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
                            <h1 style="margin:0 0 12px;font-size:18px;font-weight:700;line-height:1.3;color:#1c1917;">Account Provisioned</h1>
                            <p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#44403c;">
                                Welcome, {{ $user->full_name }},
                            </p>
                            <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#44403c;">
                                An institutional account has been provisioned for you on the WMSU REO Portal with the assigned role of <strong style="color:#1c1917;">{{ $resolvedRole }}</strong>.
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#faf8f8;border:1px solid #e5e0e0;border-radius:6px;margin:0 0 22px;">
                                <tr>
                                    <td style="padding:16px 18px;font-size:13px;line-height:1.6;color:#44403c;">
                                        <div style="margin-bottom:8px;">
                                            <span style="display:inline-block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#57534e;">Assigned Role</span><br>
                                            <strong style="font-size:14px;color:#1c1917;">{{ $resolvedRole }}</strong>
                                        </div>
                                        <div style="margin-bottom:8px;">
                                            <span style="display:inline-block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#57534e;">Login Email</span><br>
                                            <strong style="font-size:14px;color:#1c1917;">{{ $user->email }}</strong>
                                        </div>
                                        <div>
                                            <span style="display:inline-block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#57534e;">Temporary Password</span><br>
                                            <span style="font-family:Consolas,'Courier New',monospace;font-size:16px;font-weight:700;letter-spacing:1px;color:#8B0000;">{{ $temporaryPassword }}</span>
                                        </div>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px;">
                                <tr>
                                    <td style="background-color:#fdf2f2;border-radius:6px;padding:12px 14px;font-size:13px;line-height:1.55;color:#44403c;">
                                        <strong style="color:#1c1917;">First Sign-In Requirement:</strong> You will be prompted to set a permanent password immediately after signing in with the temporary credentials above.
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $resolvedLoginUrl }}" style="display:inline-block;background-color:#8B0000;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 28px;border-radius:6px;">
                                            Sign In to WMSU REO Portal
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0;font-size:12px;line-height:1.5;color:#78716c;">
                                If the button above does not open, copy this link into your browser:
                                <a href="{{ $resolvedLoginUrl }}" style="color:#8B0000;text-decoration:underline;word-break:break-all;">{{ $resolvedLoginUrl }}</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;background-color:#faf8f8;border-top:1px solid #e5e0e0;font-size:11px;line-height:1.5;color:#78716c;">
                            WMSU Research Ethics Office (Automated Account Provisioning Notice).
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
