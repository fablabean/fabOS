<?php

namespace App\Providers\Filament;

use App\Http\Controllers\Auth\IngresoDelPanelController;
use App\Http\Middleware\RequiereSegundoFactor;
use App\Models\User;
use Filament\Navigation\NavigationItem;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            // El panel lleva el nombre del laboratorio, y su logo si lo hay.
            //
            // El mismo que el sitio público: leía el archivo fijo del
            // repositorio y se quedaba con la marca vieja mientras la barra de
            // fuera ya enseñaba la nueva. Se sube en Comunicaciones → Marca.
            ->brandName(fn () => (string) config('fabos.lab.name'))
            ->brandLogo(fn () => \App\Support\Settings::logoParaLaWeb()['url']
                ?? (config('fabos.lab.logo') && is_file(public_path(config('fabos.lab.logo')))
                    ? asset(config('fabos.lab.logo'))
                    : null))
            ->brandLogoHeight('2.2rem')
            ->favicon(fn () => \App\Support\Settings::logoParaLaWeb()['url'] ?? asset('img/favicon-32.png'))
            /*
             * El buscador de arriba busca en el contenido: personas,
             * proyectos, equipos, insumos. El del menú lateral sigue siendo
             * para llegar a una sección, que es otra cosa —«¿dónde está
             * tarifas?» no se responde igual que «¿dónde está Michael?»— y
             * por eso son dos y no uno.
             *
             * Con atajo, que es como se usa en cuanto se descubre: se busca a
             * mitad de otra tarea y volver al ratón para eso cuesta más que
             * la búsqueda.
             */
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchDebounce('400ms')
            ->path('admin')
            // El ingreso es el del sitio, sin contraseñas. El formulario de
            // Filament pedía una que nadie tiene; ahora /admin/login manda a
            // /ingresar, y ahí llegan también quien cierra sesión desde el
            // panel y quien entra a /admin sin haber entrado.
            ->login(IngresoDelPanelController::class)
            // Barra lateral plegable: en pantallas de trabajo el catálogo
            // de activos necesita todo el ancho disponible.
            ->sidebarCollapsibleOnDesktop()
            // Y el contenido usa la pantalla entera. Filament la limita a 80rem
            // por defecto, que en un monitor de trabajo deja media pantalla en
            // blanco mientras la tabla de proyectos recorta nombres y esconde
            // columnas. Aquí se trabaja con listados anchos —activos, reservas,
            // movimientos—, no con artículos de lectura.
            ->maxContentWidth(Width::Full)
            /*
             * En una ficha de solo lectura, las pestañas siguen activas.
             *
             * Filament apaga por defecto los gestores de relacion en las
             * paginas de vista: sin crear, sin editar, sin borrar. Aqui esa
             * ficha es la que abre quien entra a un proyecto por su equipo, y
             * entra justo a registrar sus horas o subir una foto. Que pueda
             * o no lo decide la politica de cada pieza; la pagina no tiene
             * por que decidirlo por ella.
             */
            ->readOnlyRelationManagersOnResourceViewPagesByDefault(false)
            // Un buscador de PANTALLAS dentro del menu lateral, y el menu mas
            // apretado. Con cuarenta y cuatro entradas el menu ya no se
            // recorre con la vista: se busca. Es distinto del buscador global,
            // que busca registros.
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn (): string => view('filament.parciales.buscador-menu')->render(),
            )
            // Galería 3D → Subir modelo: el mapa de importación de three.js
            // tiene que ir antes que cualquier otro módulo de la página, o el
            // navegador lo ignora. Solo en esa pantalla.
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): string => view('filament.galeria-3d.mapa-de-importacion')->render(),
                scopes: \App\Filament\Resources\Galeria3d\Pages\SubirModelo3d::class,
            )
            // Los estilos propios del panel: el semaforo de las entregas.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.parciales.estilos')->render(),
            )
            // En la ficha de un proyecto, la barra para pasar al anterior y al
            // siguiente del listado sin volver a él.
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => \App\Support\RecorridoDeProyectos::barra(),
                scopes: [
                    \App\Filament\Resources\Projects\Pages\EditProject::class,
                    \App\Filament\Resources\Projects\Pages\ViewProject::class,
                ],
            )
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            // La entrada del panel es el Tablero, que se descubre solo en
            // App\Filament\Pages. Sin el Dashboard vacío de Filament: al entrar
            // hay que ver qué necesita atención, no una pantalla en blanco.
            ->pages([])
            // La hoja de etiquetas no es una pantalla de Filament: es una vista
            // pensada para imprimirse, sin menu ni cabecera. Pero tiene que
            // encontrarse desde el backoffice, que es donde esta quien decide
            // etiquetar el laboratorio.
            ->navigationItems([
                NavigationItem::make('Etiquetas QR')
                    ->url(fn () => route('etiquetas'), shouldOpenInNewTab: true)
                    ->icon('heroicon-o-qr-code')
                    ->group('Operación')
                    ->sort(9)
                    ->visible(fn () => auth()->user()?->hasAnyRole(User::rolesDelEquipo()) ?? false),
                // Panal Rítmico no es una pantalla de Filament sino su propia
                // página (/panal-ritmico), así que cuelga del menú como un
                // enlace. Solo aparece si el juego está encendido
                // (PANAL_RITMICO_ACTIVO) y solo para quien puede entrar a ella
                // (Administrador y Superadmin): la ruta responde 404 al resto.
                NavigationItem::make('Panal Rítmico')
                    ->url(fn () => url('/panal-ritmico'))
                    ->icon('heroicon-o-musical-note')
                    ->group('Experiencias VR')
                    ->sort(1)
                    ->visible(fn () => config('panal-ritmico.activo')
                        && (auth()->user()?->hasAnyRole([User::ROL_ADMINISTRADOR, User::ROL_SUPERADMIN]) ?? false)),
            ])
            /*
             * El orden de los grupos, escrito: arriba lo diario, abajo lo que
             * se ajusta de vez en cuando. Sin esto Filament los pone según el
             * primer elemento que encuentra de cada uno. Es el de fábrica: se
             * cambia desde Configuración → Menú (App\Support\MenuDelPanel).
             */
            ->navigationGroups(\App\Support\MenuDelPanel::GRUPOS_DE_FABRICA)
            // Los colores que se eligieron para cada grupo del menú.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => ($css = \App\Support\MenuDelPanel::estilos()) ? '<style>' . $css . '</style>' : '',
            )
            // La vista previa al compartir un enlace del panel, también. Un
            // enlace del backoffice pegado en WhatsApp llega a la pantalla de
            // ingreso, que no tenía nada: WhatsApp acababa en el favicon viejo.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('partials.compartir')->render(),
            )
            // Los anuncios con voz: el reproductor compartido, y los favoritos
            // a un clic junto al buscador. Solo para quien abre la sección.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => \App\Filament\Resources\Anuncios\AnuncioResource::canAccess()
                    ? view('filament.parciales.reproductor-de-anuncios')->render() : '',
            )
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): string => \App\Filament\Resources\Anuncios\AnuncioResource::canAccess()
                    ? \Illuminate\Support\Facades\Blade::render('<livewire:anuncios-favoritos />') : '',
            )
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                // Se aplica al panel entero: si dependiera de recordarlo en
                // cada pantalla, tarde o temprano quedaría una puerta abierta.
                RequiereSegundoFactor::class,
            ]);
    }
}
