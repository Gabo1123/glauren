@php
    use App\Modules\Chaquetas\Models\MenuItem;
    use App\Modules\Chaquetas\Models\Setting;
    $navItems = MenuItem::tree();
    $brand = \App\Modules\Chaquetas\Support\Brand::name();
    $brandLogo = Setting::get('brand_logo');
@endphp
<style>
    .tbnav{position:sticky;top:0;z-index:60;background:rgba(13,13,15,.94);backdrop-filter:blur(10px);border-bottom:2px solid #000}
    .tbnav-in{max-width:1200px;margin:0 auto;padding:0 24px;height:70px;display:flex;align-items:center;justify-content:space-between;gap:12px}
    .tb-brand{display:flex;align-items:center;gap:11px;text-decoration:none;flex:none}
    .tb-brand .mk{width:42px;height:42px;border-radius:10px;background:#e9b83f;color:#1c1503;display:grid;place-items:center;font-family:'Big Shoulders Display',sans-serif;font-weight:900;font-size:23px;border:2px solid #000;box-shadow:3px 3px 0 #000}
    .tb-brand .wm{font-family:'Big Shoulders Display',sans-serif;font-weight:800;text-transform:uppercase;font-size:24px;letter-spacing:.04em;color:#f4efe3}
    .tb-links{display:flex;gap:4px;align-items:center}
    .tb-links a{color:#f4efe3;text-decoration:none;font-family:'Big Shoulders Display',sans-serif;font-weight:700;text-transform:uppercase;letter-spacing:.05em;font-size:16px;padding:8px 14px;border-radius:8px}
    .tb-links a:hover{color:#e9b83f;background:rgba(233,184,63,.08)}
    .tb-cta{margin-left:6px;background:#e9b83f;color:#1c1503 !important;border:2px solid #000;box-shadow:3px 3px 0 #000}
    .tb-cta:hover{transform:translate(2px,2px);box-shadow:1px 1px 0 #000;background:#e9b83f !important;color:#1c1503 !important}
    .tb-sep{width:1px;height:26px;background:rgba(244,239,227,.18);margin:0 8px;flex:none}
    .tb-contact{display:inline-flex;align-items:center;gap:6px;border:2px solid #e9b83f;color:#e9b83f !important;border-radius:8px}
    .tb-contact:hover{background:#e9b83f !important;color:#1c1503 !important}
    .tb-contact.active{background:rgba(233,184,63,.14)}

    /* ===== Desplegables (abren con clic o hover) ===== */
    .tb-dd{position:relative}
    .tb-dd > .lb{cursor:pointer;display:inline-flex;align-items:center;gap:6px;color:#f4efe3;padding:8px 14px;font-family:'Big Shoulders Display',sans-serif;font-weight:700;text-transform:uppercase;letter-spacing:.05em;font-size:16px;background:none;border:none;border-radius:8px}
    .tb-dd > .lb .ar{font-size:.62em;transition:transform .2s}
    .tb-dd.open > .lb .ar{transform:rotate(180deg)}
    .tb-dd:hover > .lb{color:#e9b83f}
    .tb-dd .mn{position:absolute;top:calc(100% + 6px);left:0;background:#15151b;border:2px solid #000;border-radius:12px;min-width:260px;padding:8px;display:none;flex-direction:column;gap:2px;box-shadow:6px 6px 0 #000;z-index:65}
    .tb-dd:hover .mn,.tb-dd.open .mn{display:flex}
    .tb-dd .mn a{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:8px;font-family:'Hanken Grotesk',sans-serif;font-weight:600;font-size:14px;text-transform:none;letter-spacing:0;color:#f4efe3}
    .tb-dd .mn a:hover{background:rgba(233,184,63,.12);color:#e9b83f}

    /* ===== Accesos (Colegio / Estudiante) — premium ===== */
    .tb-auth{margin-left:2px}
    .tb-auth > .lb{border:2px solid rgba(233,184,63,.5);border-radius:8px;color:#e9b83f}
    .tb-auth.open > .lb,.tb-auth:hover > .lb{background:rgba(233,184,63,.12)}
    .tb-auth .mn{min-width:280px}
    .tb-auth .mn .mhd{font-family:'Big Shoulders Display',sans-serif;font-weight:800;text-transform:uppercase;letter-spacing:.06em;font-size:11px;color:#8a8a97;padding:6px 10px 4px}
    .tb-auth .mn a.prim{background:#e9b83f;color:#1c1503;border:2px solid #000;box-shadow:3px 3px 0 #000;margin:2px 0 4px}
    .tb-auth .mn a.prim:hover{transform:translate(1px,1px);box-shadow:2px 2px 0 #000;background:#e9b83f;color:#1c1503}
    .tb-auth .mn a .ic{font-size:18px;width:26px;text-align:center;flex:none}
    .tb-auth .mn a .tx{display:flex;flex-direction:column;line-height:1.25}
    .tb-auth .mn a .tx b{font-weight:800}
    .tb-auth .mn a .tx small{font-weight:500;color:#8a8a97;font-size:12px}
    .tb-auth .mn a.prim .tx small{color:#6a560f}

    .tb-tog{display:none;background:#e9b83f;border:2px solid #000;color:#1c1503;width:46px;height:46px;border-radius:8px;font-size:22px;cursor:pointer;box-shadow:3px 3px 0 #000;line-height:1}
    .tb-close{display:none}
    .tb-backdrop{display:none}

    @media(max-width:860px){
        .tb-links{position:fixed;top:0;right:0;bottom:0;width:min(86vw,340px);flex-direction:column;align-items:stretch;gap:2px;background:#121216;border-left:2px solid #000;padding:74px 18px 32px;transform:translateX(106%);transition:transform .28s ease;z-index:75;overflow-y:auto;overscroll-behavior:contain}
        body.tb-open{overflow:hidden}
        body.tb-open .tb-links{transform:translateX(0)}
        .tb-backdrop{display:block;position:fixed;inset:0;background:rgba(0,0,0,.55);opacity:0;pointer-events:none;transition:opacity .28s;z-index:74}
        body.tb-open .tb-backdrop{opacity:1;pointer-events:auto}
        .tb-links a{font-size:18px;padding:13px 14px}
        .tb-cta{margin-left:0;justify-content:center;text-align:center;margin-top:10px}
        .tb-sep{width:100%;height:1px;margin:10px 0}
        .tb-contact{justify-content:center;text-align:center;margin-top:2px}
        .tb-tog{display:grid;place-items:center;z-index:80}
        /* Los desplegables inician cerrados y se abren al tocar */
        .tb-dd{border-bottom:1px solid rgba(244,239,227,.08)}
        .tb-dd > .lb{width:100%;justify-content:space-between;font-size:19px;padding:14px 14px}
        .tb-dd .mn{position:static;display:none;border:none;box-shadow:none;background:transparent;padding:0 0 10px 10px;min-width:0}
        .tb-dd:hover .mn{display:none}
        .tb-dd.open .mn{display:flex}
        .tb-auth > .lb{border:none;border-radius:0}
        .tb-auth .mn a.prim{box-shadow:none}
        .tb-close{display:grid;place-items:center;position:absolute;top:16px;right:16px;width:42px;height:42px;border-radius:8px;background:none;border:2px solid rgba(244,239,227,.2);color:#f4efe3;font-size:20px;cursor:pointer;z-index:80}
    }
</style>
<nav class="tbnav">
    <div class="tbnav-in">
        <a href="{{ route('home') }}" class="tb-brand">
            @if($brandLogo)<img src="{{ $brandLogo }}" alt="{{ $brand }}" style="height:42px;filter:brightness(0) invert(1)">
            @else<span class="mk">G</span><span class="wm">{{ $brand }}</span>@endif
        </a>
        <div class="tb-backdrop" onclick="document.body.classList.remove('tb-open')"></div>
        <div class="tb-links" id="tbLinks">
            <button class="tb-close" type="button" aria-label="Cerrar menú" onclick="document.body.classList.remove('tb-open')">✕</button>
            @foreach($navItems as $it)
                {{-- Ocultos del menú: Contáctenos tiene su botón; Seguimiento y Colegios están en los accesos --}}
                @php $oculto = in_array(trim((string) $it->url, '/'), ['contacto', 'mi-chaqueta', 'colegios'], true); @endphp
                @if($oculto) @continue @endif
                @if($it->children->count())
                    <div class="tb-dd">
                        <button type="button" class="lb">{{ $it->label }} <span class="ar">▾</span></button>
                        <div class="mn">@foreach($it->children as $ch)<a href="{{ $ch->url }}">{{ $ch->label }}</a>@endforeach</div>
                    </div>
                @else
                    <a href="{{ $it->url }}" class="{{ trim((string)$it->url,'/') === trim(request()->path(),'/') ? 'active' : '' }}">{{ $it->label }}</a>
                @endif
            @endforeach

            {{-- Accesos: Colegio y Estudiante --}}
            <div class="tb-dd tb-auth">
                <button type="button" class="lb">🏫 Colegio <span class="ar">▾</span></button>
                <div class="mn">
                    <div class="mhd">Portal del colegio</div>
                    <a class="prim" href="{{ route('portal.login') }}"><span class="ic">🔑</span><span class="tx"><b>Entrar al portal</b><small>Avance, pagos y diseño del curso</small></span></a>
                    <a href="{{ route('colegios') }}"><span class="ic">ℹ️</span><span class="tx"><b>¿Cómo funciona?</b><small>Para colegios y cursos</small></span></a>
                </div>
            </div>
            <div class="tb-dd tb-auth">
                <button type="button" class="lb">🎓 Estudiante <span class="ar">▾</span></button>
                <div class="mn">
                    <div class="mhd">Portal del estudiante</div>
                    <a class="prim" href="{{ route('student.login') }}"><span class="ic">🔑</span><span class="tx"><b>Entrar a mi portal</b><small>Tu perfil, el muro y tu chaqueta</small></span></a>
                </div>
            </div>

            <span class="tb-sep"></span>
            <a href="{{ route('contacto') }}" class="tb-contact {{ request()->routeIs('contacto') ? 'active' : '' }}"><span class="ic">✉️</span> Contáctenos</a>
            <a href="{{ route('personalizar') }}" class="tb-cta">Diseña la tuya →</a>
        </div>
        <button class="tb-tog" type="button" aria-label="Abrir menú" onclick="document.body.classList.toggle('tb-open')">☰</button>
    </div>
</nav>
<script>
(function(){
    // Desplegables: abrir/cerrar con clic (funciona en desktop y en móvil)
    document.querySelectorAll('.tbnav .tb-dd > .lb').forEach(function(lb){
        lb.addEventListener('click', function(e){
            e.preventDefault(); e.stopPropagation();
            var dd = lb.parentElement;
            var abierto = dd.classList.contains('open');
            document.querySelectorAll('.tbnav .tb-dd.open').forEach(function(o){ o.classList.remove('open'); });
            if (!abierto) dd.classList.add('open');
        });
    });
    // Cerrar los desplegables al tocar fuera
    document.addEventListener('click', function(e){
        if (!e.target.closest('.tb-dd')) {
            document.querySelectorAll('.tbnav .tb-dd.open').forEach(function(o){ o.classList.remove('open'); });
        }
    });
})();
</script>
