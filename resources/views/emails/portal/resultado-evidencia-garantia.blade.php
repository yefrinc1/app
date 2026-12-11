<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>{{ $aprobada ? 'Garantía activada' : 'Nueva evidencia requerida' }} · MRJUEGOZ</title>
    <style>
        @media only screen and (max-width: 620px) {
            .email-shell { width: 100% !important; }
            .email-padding { padding-left: 22px !important; padding-right: 22px !important; }
            .hero-title { font-size: 28px !important; line-height: 34px !important; }
            .detail-cell { display: block !important; width: 100% !important; padding: 0 0 10px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background:#020617; color:#f8fafc; font-family:Arial,Helvetica,sans-serif;">
    <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:transparent;">{{ $aprobada ? 'Tu garantía quedó activa.' : 'Debes adjuntar una evidencia nueva para activar la garantía.' }}</div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%; background:#020617;">
        <tr><td align="center" style="padding:32px 12px;">
            <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" class="email-shell" style="width:600px; max-width:600px;">
                <tr><td style="height:5px; border-radius:18px 18px 0 0; background:{{ $aprobada ? '#16a34a' : '#dc2626' }}; font-size:0; line-height:0;">&nbsp;</td></tr>
                <tr><td style="overflow:hidden; border:1px solid #1e293b; border-top:0; border-radius:0 0 18px 18px; background:#0f172a; box-shadow:0 18px 50px rgba(0,0,0,.35);">
                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                        <tr><td align="center" class="email-padding" style="padding:30px 42px 20px; background:#111827; border-bottom:1px solid #1e293b;">
                            <img src="{{ config('mail.brand_logo_url') }}" width="76" alt="MRJUEGOZ" style="display:block; width:76px; max-width:76px; height:auto; margin:0 auto 14px; border:0;">
                            <div style="font-size:21px; line-height:26px; font-weight:900; letter-spacing:2px; color:#ffffff;">MRJUEGOZ</div>
                            <div style="margin-top:7px; font-size:11px; line-height:16px; font-weight:700; letter-spacing:3px; color:#fca5a5;">GARANTÍA GAMER</div>
                        </td></tr>
                        <tr><td class="email-padding" style="padding:38px 42px 12px;">
                            <div style="display:inline-block; padding:7px 12px; border:1px solid {{ $aprobada ? '#166534' : '#7f1d1d' }}; border-radius:999px; background:{{ $aprobada ? '#052e16' : '#450a0a' }}; color:{{ $aprobada ? '#bbf7d0' : '#fecaca' }}; font-size:11px; line-height:14px; font-weight:800; letter-spacing:1.5px;">{{ $aprobada ? '🛡️ EVIDENCIA APROBADA' : '⚠️ EVIDENCIA RECHAZADA' }}</div>
                            <h1 class="hero-title" style="margin:20px 0 12px; color:#ffffff; font-size:34px; line-height:40px; font-weight:900;">{{ $aprobada ? '¡Tu garantía está activa!' : 'Necesitamos una nueva evidencia' }}</h1>
                            <p style="margin:0; color:#cbd5e1; font-size:16px; line-height:26px;">Hola, <strong style="color:#ffffff;">{{ $nombre }}</strong>. {{ $aprobada ? 'Revisamos tu evidencia y la instalación quedó protegida por la garantía de MRJUEGOZ.' : 'Revisamos el archivo, pero no pudimos activar la garantía con la evidencia enviada.' }}</p>
                        </td></tr>
                        <tr><td class="email-padding" style="padding:22px 42px 4px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                                <td width="50%" class="detail-cell" style="width:50%; padding-right:5px; vertical-align:top;">
                                    <div style="padding:15px; border:1px solid #1e293b; border-radius:12px; background:#020617; color:#94a3b8; font-size:12px; line-height:18px;">
                                        JUEGO
                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%; margin-top:8px;">
                                            <tr>
                                                @if($imagenJuego)
                                                    <td width="48" style="width:48px; padding-right:10px; vertical-align:middle;">
                                                        <img src="{{ $imagenJuego }}" width="48" height="60" alt="{{ $juego }}" style="display:block; width:48px; height:60px; object-fit:cover; border:1px solid #334155; border-radius:8px;">
                                                    </td>
                                                @endif
                                                <td style="vertical-align:middle;"><strong style="color:#ffffff; font-size:14px; line-height:20px;">{{ $juego }}</strong></td>
                                            </tr>
                                        </table>
                                    </div>
                                </td>
                                <td width="50%" class="detail-cell" style="width:50%; padding-left:5px; vertical-align:top;"><div style="padding:15px; border:1px solid #1e293b; border-radius:12px; background:#020617; color:#94a3b8; font-size:12px; line-height:18px;">CUENTA<br><strong style="color:#ffffff; font-size:14px;">{{ $tipoCuenta }} · {{ $consola }}</strong></div></td>
                            </tr></table>
                        </td></tr>
                        @unless($aprobada)
                            <tr><td class="email-padding" style="padding:20px 42px 0;">
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid #7f1d1d; border-radius:12px; background:#2b0b0b;"><tr><td style="padding:15px 17px; color:#fecaca; font-size:13px; line-height:21px;"><strong style="color:#ffffff;">Motivo de la revisión:</strong><br>{{ $motivoRechazo ?: 'La evidencia no permite confirmar correctamente la instalación.' }}</td></tr></table>
                                <p style="margin:16px 0 0; color:#cbd5e1; font-size:14px; line-height:23px;">Ingresa nuevamente al juego, revisa las instrucciones y adjunta una evidencia nueva. La garantía se activará cuando sea aprobada.</p>
                            </td></tr>
                        @endunless
                        <tr><td class="email-padding" style="padding:24px 42px 34px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td align="center" style="border-radius:12px; background:{{ $aprobada ? '#16a34a' : '#dc2626' }};"><a href="{{ $urlJuego }}" style="display:block; padding:16px 22px; border-radius:12px; color:#ffffff; font-size:16px; line-height:20px; font-weight:900; text-decoration:none; letter-spacing:.3px;">{{ $aprobada ? 'VER MI GARANTÍA' : 'SUBIR NUEVA EVIDENCIA' }}&nbsp; →</a></td></tr></table>
                            <p style="margin:18px 0 0; color:#64748b; font-size:12px; line-height:19px;">También puedes entrar al portal y abrir este juego desde “Mis juegos”.</p>
                        </td></tr>
                    </table>
                </td></tr>
                <tr><td align="center" style="padding:22px 24px 0; color:#64748b; font-size:11px; line-height:18px;">MRJUEGOZ · Tus juegos siempre disponibles en un solo lugar</td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
