@php
    $resolvedActionUrl = $actionUrl ?? rtrim((string) config('app.url'), '/');
    $resolvedActionLabel = $actionLabel ?? 'Open Portal';
    $settingsUrl = rtrim((string) config('app.url'), '/') . '/account/settings';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background-color:#faf8f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1c1917;-webkit-font-smoothing:antialiased;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#faf8f8;padding:28px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:580px;background-color:#ffffff;border:1px solid #e5e0e0;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#8B0000;border-bottom:3px solid #1a0505;padding:22px 28px;color:#ffffff;">
                            <div style="font-size:11px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#f5c7c7;">Western Mindanao State University</div>
                            <div style="font-size:18px;font-weight:700;line-height:1.3;margin-top:4px;color:#ffffff;">Research Ethics Office (REO)</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 12px;font-size:18px;font-weight:700;line-height:1.35;color:#1c1917;">{{ $heading }}</h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#44403c;">
                                Hello {{ $recipient->first_name }},
                            </p>

                            @if($protocol)
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;">
                                    <tr>
                                        <td style="background-color:#f6f4f3;border:1px solid #e5e0e0;border-radius:6px;padding:14px 16px;">
                                            <div style="font-family:Consolas,'Courier New',monospace;font-size:12px;font-weight:700;color:#8B0000;margin-bottom:4px;">{{ $protocol->display_code }}</div>
                                            <div style="font-size:14px;font-weight:600;line-height:1.45;color:#1c1917;">{{ $protocol->study_title }}</div>
                                            @if($protocol->status)
                                                <div style="margin-top:6px;font-size:11px;font-weight:700;letter-spacing:0.8px;text-transform:uppercase;color:#57534e;">
                                                    Current Status: {{ $protocol->status->label() }}
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <div style="font-size:14px;line-height:1.65;color:#292524;white-space:pre-line;margin:0 0 24px;">{{ $bodyText }}</div>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $resolvedActionUrl }}" style="display:inline-block;background-color:#8B0000;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 28px;border-radius:6px;">
                                            {{ $resolvedActionLabel }}
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0;font-size:12px;line-height:1.5;color:#78716c;">
                                Direct link:
                                <a href="{{ $resolvedActionUrl }}" style="color:#8B0000;text-decoration:underline;word-break:break-all;">{{ $resolvedActionUrl }}</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;background-color:#faf8f8;border-top:1px solid #e5e0e0;font-size:11px;line-height:1.5;color:#78716c;">
                            You received this workflow notification from the WMSU REO Portal. Manage notification preferences in <a href="{{ $settingsUrl }}" style="color:#8B0000;text-decoration:underline;">Account Settings</a>.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
