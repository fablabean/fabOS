<div style="display:grid;gap:1rem;font-size:.9rem;line-height:1.5">
    @unless ($configurada)
        <p style="color:#dc2626"><strong>Falta la clave en el servidor.</strong> Pon <code>TTN_WEBHOOK_CLAVE</code> en el <code>.env</code> y rehaz la caché de configuración; mientras tanto el webhook responde 503.</p>
    @endunless

    <p>En la consola de TTN: tu aplicación → <strong>Integrations → Webhooks → Add webhook → Custom webhook</strong>.</p>

    <dl style="display:grid;grid-template-columns:max-content 1fr;gap:.4rem 1rem">
        <dt>Webhook format</dt>
        <dd><code>JSON</code></dd>
        <dt>Base URL</dt>
        <dd><code style="word-break:break-all">{{ $url }}</code></dd>
        <dt>Additional headers</dt>
        <dd><code>Authorization</code> = <code style="word-break:break-all">Bearer {{ $clave ?? '<la clave de TTN_WEBHOOK_CLAVE>' }}</code></dd>
        <dt>Enabled event types</dt>
        <dd>Solo <strong>Uplink message</strong>, con la ruta vacía. Lo demás, apagado.</dd>
    </dl>

    @if ($configurada && ! $clave)
        <p>La clave solo la ve el superadmin.</p>
    @endif

    <p>Cada nodo de la aplicación aparece aquí solo con su primer dato. Si TTN ya decodifica (el AM107 trae su formateador desde el repositorio de dispositivos) se usa eso; si no, fabOS entiende directamente el formato de Milesight.</p>

    <p>El AM107 manda un dato cada 10 minutos de fábrica. Para verlo más seguido, cambia el intervalo con la app ToolBox de Milesight (por NFC).</p>
</div>
