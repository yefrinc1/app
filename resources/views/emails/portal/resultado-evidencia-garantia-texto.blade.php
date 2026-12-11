MRJUEGOZ - {{ $aprobada ? 'GARANTÍA ACTIVADA' : 'NUEVA EVIDENCIA REQUERIDA' }}

Hola, {{ $nombre }}.

@if($aprobada)
Revisamos tu evidencia de {{ $juego }} y fue aprobada. Tu garantía quedó activa.
@else
Revisamos tu evidencia de {{ $juego }}, pero no fue aprobada y todavía no pudimos activar la garantía.

Motivo: {{ $motivoRechazo ?: 'La evidencia no permite confirmar correctamente la instalación.' }}

Debes ingresar nuevamente al juego y adjuntar una evidencia nueva.
@endif

Juego: {{ $juego }}
Cuenta: {{ $tipoCuenta }} - {{ $consola }}

{{ $aprobada ? 'Consulta tu garantía' : 'Sube una nueva evidencia' }}:
{{ $urlJuego }}

MRJUEGOZ - Tus juegos siempre disponibles en un solo lugar
