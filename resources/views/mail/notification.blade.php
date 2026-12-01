Hola {{ $recipientName }},

{{ $institutionName }} te informa:

{{ $title }}

{{ $bodyText }}
@if ($actionUrl)

Puedes consultarlo en el plantel:
{{ $actionUrl }}
@endif

—
Este correo es informativo y no incluye documentos adjuntos ni calificaciones detalladas por privacidad.
