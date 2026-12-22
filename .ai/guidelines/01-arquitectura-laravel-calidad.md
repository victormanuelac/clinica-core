# Reglas de Arquitectura Laravel, Frontend y Calidad

## 1. Estándares PHP y Laravel
- Todo archivo PHP DEBE iniciar con `declare(strict_types=1);`.
- Usa type hints explícitos en todos los parámetros, propiedades y tipos de retorno. Usa `readonly` en DTOs y Actions sin estado mutable.
- Aplica el **Patrón de 5 Pasos**: Data Design → Business Logic (`App\Actions`) → Entry Point (Controllers/Livewire delgados) → Integraciones (`App\Services\Integrations` con Interfaces) → Verification (Tests + Larastan + Pint).
- Prohibido escribir lógica de negocio compleja, transacciones multi-tabla o llamadas HTTP externas dentro de Controllers, componentes Livewire o vistas Blade.
- Prohibido usar `dd()`, `dump()`, `var_dump()`, `ray()` o `env()` fuera de `config/*.php`.

## 2. Seguridad por Diseño (Checklist Input → Authorize → Audit)
- **Input:** Valida toda entrada mediante `FormRequest` (o propiedades/reglas estrictas en Livewire). Jamás uses `$request->all()` ni `$guarded = []`.
- **Authorize:** Toda acción sobre recursos clínicos o administrativos DEBE pasar por una `Policy` o `Gate` explícita.
- **RBAC (`spatie/laravel-permission`):** Trabajar siempre con `teams => true` enlazado a `tenant_id`. Nunca verificar roles sin contexto de tenant activo.
- **Audit:** Toda lectura, creación, firma o exportación de HCE debe registrar un evento en la bitácora inmutable de auditoría (`user_id`, `tenant_id`, `action`, `auditable_type`, `auditable_id`, `ip`, `timestamp`).

## 3. Frontend: Livewire + Blade + `livewire/blaze` + Stark Sand
- Prioriza UX de **curva de aprendizaje corta** (referencia: `docs/03_ux_seguridad_y_roadmap.md`, `docs/05_guia_vistas_funcionales.html` y `docs/09_sistema_diseno_stark_sand.md`): máximo 3 clics en tareas frecuentes, HCE en 3 columnas, atajos de teclado y sistema visual **Stark Sand** en modo claro único (componentes `<x-stark-*>` y Flux UI Free).
- Al usar `livewire/blaze`:
  - **PROHIBIDO** aplicar `fold: true` en componentes que dependan de `auth()`, sesión, `tenant_id`, CSRF, permisos o datos de pacientes.
  - Reservar *compile-time folding* únicamente para átomos de UI puros y estáticos (íconos, badges sin estado de sesión, botones base).
- Evita consultas N+1 en componentes Livewire usando eager loading (`with()`) y propiedades computadas (`#[Computed]`).
- Si un componente Livewire usa traits PHP de validación o reglas compartidas, prefiere formato **MFC** (`--mfc`) para que PHPStan/Larastan analice el archivo `.php` del componente.

## 4. Testing y Verificación Obligatoria
- Ninguna tarea se considera completa sin tests en **Pest** (Feature tests para flujos completos y autorización multi-tenant; Unit tests para reglas clínicas y validaciones RIPS).
- Todo test de endpoint o componente clínico debe incluir al menos un caso negativo verificando aislamiento entre tenants (un usuario del Tenant A no puede leer ni modificar recursos del Tenant B).
- Antes de finalizar cualquier cambio, valida que pasen: `./vendor/bin/pint --test`, `./vendor/bin/phpstan analyse` y `php artisan test`.