<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subjectLine ?: 'HRIS' }}</title>
</head>
<body style="margin:0; padding:0; background-color:#F2F4F4; font-family:Arial, Helvetica, sans-serif; color:#333333;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F2F4F4;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"
                   style="width:100%; max-width:600px; background-color:#FFFFFF; border-radius:6px; overflow:hidden;">

                {{-- Header --}}
                <tr>
                    <td align="center" style="background-color:#0E4B4B; padding:24px 24px 20px;">
                        @if (is_file(storage_path('logo/logo.png')))
                        <img src="{{ $message->embed(storage_path('logo/logo.png')) }}" alt="First Resources Ltd"
                             width="80" style="display:block; width:80px; height:auto; border:0;">
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="background-color:#5BA235; height:4px; font-size:0; line-height:0;">&nbsp;</td>
                </tr>

                {{-- Title --}}
                <tr>
                    <td style="padding:32px 32px 8px;">
                        <h1 style="margin:0; font-size:20px; line-height:28px; color:#0E4B4B; font-weight:bold;">
                            {{ $subjectLine ?: 'HRIS' }}
                        </h1>
                    </td>
                </tr>

                {{-- Body --}}
                <tr>
                    <td style="padding:8px 32px 8px; font-size:15px; line-height:24px; color:#333333;">
                        @if ($recipientName)
                            <p style="margin:0 0 16px;">Dear {{ $recipientName }},</p>
                        @endif
                        {{-- **text** in the body is shown bold blue --}}
                        <p style="margin:0;">{!! preg_replace('/\*\*(.+?)\*\*/s', '<strong style="color:#0000FF;">$1</strong>', nl2br(e($body))) !!}</p>
                    </td>
                </tr>

                {{-- Date | Description --}}
                @php
                    $hasDescription = trim((string)$description) !== '';
                    $showTable = $hasDescription || !empty($outro);
                    $dateText = $showTable ? ($details['Date'] ?? null) : null;
                    if ($dateText !== null) unset($details['Date']);
                @endphp
                @if ($showTable)
                    <tr>
                        <td style="padding:16px 32px 8px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                   style="border:1px solid #E1E6E6; border-radius:4px; font-size:14px;">
                                <tr>
                                    <td width="35%" valign="top"
                                        style="padding:10px 14px; background-color:#F7F9F9; color:#0E4B4B; font-weight:bold; border-bottom:1px solid #E1E6E6;">
                                        Date
                                    </td>
                                    <td valign="top"
                                        style="padding:10px 14px; background-color:#F7F9F9; color:#0E4B4B; font-weight:bold; border-bottom:1px solid #E1E6E6;">
                                        Description
                                    </td>
                                </tr>
                                <tr>
                                    <td width="35%" valign="top" style="padding:10px 14px; color:#333333;">
                                        {!! nl2br(e($dateText ?? '-')) !!}
                                    </td>
                                    <td valign="top" style="padding:10px 14px; color:#333333;">
                                        {!! $hasDescription ? nl2br(e($description)) : '-' !!}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif

                {{-- Outro, e.g. "Has been approved by ..." --}}
                @if (!empty($outro))
                    <tr>
                        <td style="padding:16px 32px 0; font-size:15px; line-height:24px; color:#333333;">
                            <p style="margin:0;">{!! preg_replace('/\*\*(.+?)\*\*/s', '<strong style="color:#0000FF;">$1</strong>', nl2br(e($outro))) !!}</p>
                        </td>
                    </tr>
                @endif

                {{-- Details --}}
                @if (!empty($details))
                    <tr>
                        <td style="padding:16px 32px 8px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                   style="border:1px solid #E1E6E6; border-radius:4px; font-size:14px;">
                                @foreach ($details as $label => $value)
                                    <tr>
                                        <td width="35%" valign="top"
                                            style="padding:10px 14px; background-color:#F7F9F9; color:#0E4B4B; font-weight:bold; border-bottom:1px solid #E1E6E6;">
                                            {{ $label }}
                                        </td>
                                        <td valign="top"
                                            style="padding:10px 14px; color:#333333; border-bottom:1px solid #E1E6E6;">
                                            {!! nl2br(e($value)) !!}
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                @endif

                {{-- Action button --}}
                @php
                    $buttons = array_filter(array_merge($actionUrl ? [($actionText ?: 'Open HRIS') => $actionUrl] : [], $actions));
                @endphp
                @if ($buttons)
                    <tr>
                        <td align="center" style="padding:24px 32px 8px;">
                            @foreach ($buttons as $text => $url)
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table; margin:0 4px 8px;">
                                    <tr>
                                        <td align="center" style="background-color:#5BA235; border-radius:4px;">
                                            <a href="{{ $url }}" target="_blank"
                                               style="display:inline-block; padding:12px 28px; font-size:15px; font-weight:bold; color:#FFFFFF; text-decoration:none;">
                                                {{ $text }}
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            @endforeach
                        </td>
                    </tr>
                    @if ($actionUrl)
                        <tr>
                            <td style="padding:12px 32px 0; font-size:12px; line-height:18px; color:#777777; text-align:center;">
                                If the button does not work, copy this link into your browser:<br>
                                <a href="{{ $actionUrl }}" style="color:#0E4B4B; word-break:break-all;">{{ $actionUrl }}</a>
                            </td>
                        </tr>
                    @endif
                @endif

                {{-- Attachment note --}}
                @if (!empty($attachmentFiles))
                    <tr>
                        <td style="padding:20px 32px 0; font-size:13px; color:#555555;">
                            Please find the attached file(s) with this email.
                        </td>
                    </tr>
                @endif

                {{-- Closing --}}
                <tr>
                    <td style="padding:24px 32px 0; font-size:15px; line-height:24px; color:#333333;">
                        <p style="margin:0 0 16px;">Thank you for your attention.</p>
                        <p style="margin:0;">HR Department</p>
                    </td>
                </tr>

                <tr><td style="height:32px; font-size:0; line-height:0;">&nbsp;</td></tr>

                {{-- Footer --}}
                <tr>
                    <td align="center" style="background-color:#0E4B4B; padding:20px 32px; font-size:12px; line-height:18px; color:#CFE3E3;">
                        <strong style="color:#FFFFFF;">First Resources Ltd</strong><br>
                        This is an automated message, please do not reply.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
