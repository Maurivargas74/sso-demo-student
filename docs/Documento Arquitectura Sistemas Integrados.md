# DOCUMENTO DE ARQUITECTURA

## Sistemas Integrados al SSO Central

# Vision General

## Objetivo

Definir la arquitectura estandar que deben seguir los sistemas que se integraran al SSO central, garantizando:

* Autenticacion centralizada mediante OAuth2
* Bootstrap inicial de usuario y teams
* Autorizacion local basada en snapshot sincronizado desde el SSO
* Sincronizacion de roles y permisos por webhook y cron/manual
* Actualizacion de cambios por webhook del SSO
* Sincronizacion correctiva por cron o disparo manual
* Soporte opcional para Teams (segun necesidad del sistema)
* Arquitectura limpia basada en:

```
Models -> Services -> Controllers
```

---

# Principios de Integracion

1. El SSO es la unica fuente de verdad para:

* Identidad del usuario
* Estado del usuario (activo/inactivo)
* Roles
* Permisos
* Teams

2. Los sistemas integrados:

* No almacenan contrasenas
* No gestionan autenticacion propia
* No consultan permisos al SSO en cada request funcional
* Resuelven autorizacion localmente (middleware, policies, gates)
* Mantienen snapshot local de autorizacion y lo sincronizan

3. Modelo de operacion recomendado:

* Login centralizado por OAuth2
* Bootstrap inicial con `/api/me` (usuario y teams)
* Webhook del SSO para cambios de roles y permisos
* Cron/manual para correccion de desalineaciones

---

# Arquitectura General

```
Sistema Integrado
|
|-- Core
|   |-- Models
|   |-- Services
|   |-- Controllers
|
|-- Modules
|   |-- Auth (Cliente OAuth2)
|   `-- Dominio del Sistema
|
|-- Infrastructure
|   |-- Middleware
|   |-- Providers
|   `-- Repositories (opcional)
|
`-- Integracion
    `-- SSO Central (OAuth2 + API bootstrap + webhook)
```

---

# Modelo de Integracion (Obligatorio)

## Flujo real

1. El usuario inicia sesion usando el SSO central
2. El sistema integrado obtiene el `access_token`
3. El backend consulta una vez `/api/me` para bootstrap de sesion (usuario y teams)
4. El sistema integrado guarda perfil local y contexto de teams
5. Roles y permisos se sincronizan por webhook del SSO
6. Como respaldo, el sistema integrado ejecuta sincronizacion por cron o manual
7. Las autorizaciones de permisos se resuelven localmente contra el snapshot sincronizado

---

# Datos Locales Minimos para Autorizacion

Cada sistema integrado debe mantener una copia local minima:

* user_profiles
* roles
* permissions
* user_roles
* role_permissions
* user_permissions (si existen permisos directos)
* team_user (si aplica multi-institucion)

No se debe depender de llamadas remotas al SSO para cada middleware, policy o gate.

---

# Modalidades de Integracion

## 1. Sistema sin Teams

El sistema:

* No maneja separacion por institucion
* Consume identidad y autorizacion desde snapshot local
* No requiere columna `team_id` en su dominio

## 2. Sistema con Teams (Opcional)

El sistema:

* Mantiene membresias de teams sincronizadas desde SSO
* Filtra informacion por team cuando aplique
* Aisla datos por team segun reglas del dominio

---

# Arquitectura por Capas

## 1. MODELS

Representan datos y relaciones del sistema integrado.

## UserProfile (Referencia al SSO)

```php
class UserProfile extends Model
{
    protected $fillable = [
        'sso_id',
        'name',
        'email',
        'is_active'
    ];
}
```

## Ejemplo Dominio

Sin Teams:

```php
class Project extends Model
{
    protected $fillable = [
        'name',
        'description',
        'status'
    ];
}
```

Con Teams:

```php
class Project extends Model
{
    protected $fillable = [
        'team_id',
        'name',
        'description',
        'status'
    ];
}
```

---

## 2. SERVICES

## SsoService

```php
class SsoService
{
    public function getMe(string $token): array
    {
        $response = Http::withToken($token)
            ->get(config('services.sso.url') . '/api/me');

        return $response->json();
    }

    public function syncAuthorizationCatalogs(): void
    {
        // Sincroniza roles/permisos desde endpoints de catalogo
        // cuando se ejecuta el proceso correctivo por cron/manual.
    }
}
```

## UserSyncService

```php
class UserSyncService
{
    public function syncFromMePayload(array $payload)
    {
        return UserProfile::updateOrCreate(
            ['sso_id' => $payload['id']],
            [
                'name' => $payload['name'],
                'email' => $payload['email'],
                'is_active' => $payload['is_active']
            ]
        );
    }
}
```

## AuthorizationSnapshotService

```php
class AuthorizationSnapshotService
{
    public function syncUserAssignments(array $payload): void
    {
        // Actualiza roles, permisos y teams locales del usuario
        // con base en los datos sincronizados desde SSO.
    }

    public function hasPermission(int $userId, string $permission): bool
    {
        return UserPermissionView::query()
            ->where('user_id', $userId)
            ->where('permission', $permission)
            ->exists();
    }
}
```

---

## 3. CONTROLLERS

Los controllers validan request, llaman services y devuelven respuesta.

## AuthController

```php
class AuthController extends Controller
{
    public function callback(Request $request, SsoService $ssoService)
    {
        $token = $this->exchangeCode($request->code);

        $me = $ssoService->getMe($token);

        $user = app(UserSyncService::class)->syncFromMePayload($me);

        auth()->login($user);

        return redirect('/dashboard');
    }
}
```

## SsoWebhookController

```php
class SsoWebhookController extends Controller
{
    public function authorizationUpdated(Request $request)
    {
        $this->validateWebhook($request);

        foreach ($request->input('changes', []) as $change) {
            app(AuthorizationSnapshotService::class)->applyChange($change);
        }

        return response()->json(['ok' => true]);
    }
}
```

---

# Middleware Requeridos

## AuthenticateWithSSO

Verifica sesion valida del usuario autenticado via SSO.

## EnsurePermission

```php
public function handle($request, Closure $next, $permission)
{
    $userId = auth()->id();

    if (!app(AuthorizationSnapshotService::class)->hasPermission($userId, $permission)) {
        abort(403);
    }

    return $next($request);
}
```

---

# Flujo de Autenticacion y Bootstrap

1. Usuario accede al sistema integrado
2. Frontend redirige al usuario a `/oauth/authorize`
3. El SSO autentica y retorna `authorization_code`
4. Backend intercambia codigo en `/oauth/token`
5. Backend consulta `/api/me` una sola vez para bootstrap de usuario y teams
6. Backend sincroniza perfil local y teams
7. Roles/permisos se actualizan por webhook y por proceso cron/manual
8. Sistema autoriza localmente en base al snapshot sincronizado

Regla: el frontend no consume endpoints del SSO distintos a la redireccion del navegador a `/oauth/authorize`.

---

# Endpoints y Rutas del SSO que Debe Usar el Sistema Integrado

Esta seccion define los endpoints del SSO central y el contrato de consumo del sistema integrado.
La autorizacion funcional del sistema integrado se resuelve localmente contra snapshot sincronizado; no se consulta permiso por permiso al SSO en cada request.

---

## 1. Autenticacion OAuth2

### `/oauth/authorize`

**Metodo:** GET  
**Descripcion:**  
Endpoint para iniciar el flujo OAuth2 Authorization Code. El navegador del usuario se redirige al SSO para autenticacion y consentimiento.

**Parametros:**

* `client_id` - Identificador del sistema integrado
* `redirect_uri` - URL de retorno del sistema integrado
* `response_type` - Siempre `code`
* `scope` - Opcional
* `state` - Token anti-CSRF

**Respuesta:** Redireccion al `redirect_uri` con `authorization_code` y `state`.

**Consumo:** solo frontend via redireccion de navegador. No expone `client_secret`.

---

### `/oauth/token`

**Metodo:** POST  
**Descripcion:**  
Endpoint para intercambiar `authorization_code` por `access_token`.

**Parametros:**

* `grant_type` - `authorization_code`
* `client_id` / `client_secret` - Solo backend
* `code` - Codigo de autorizacion
* `redirect_uri` - Debe coincidir con la de autorizacion

**Respuesta:**

```json
{
    "access_token": "string",
    "expires_in": 3600,
    "token_type": "Bearer"
}
```

**Consumo:** solo backend del sistema integrado.

---

## 2. Bootstrap de Sesion (Inicial)

### `/api/me`

**Metodo:** GET  
**Descripcion:**  
Devuelve el usuario autenticado y sus teams efectivos para bootstrap inicial de sesion.
En la fase inicial, este endpoint no se usa para poblar roles/permisos locales.

**Headers:**  
`Authorization: Bearer <access_token>`

**Respuesta:**

```json
{
        "id": 123,
        "name": "Juan Perez",
        "email": "juan@example.com",
        "is_active": true,
        "teams": [
            { "id": 1, "name": "Institucion A" },
            { "id": 2, "name": "Institucion B" }
        ]
}
```

**Consumo:** backend del sistema integrado durante login/bootstrap.

**Regla de uso:** no consultar este endpoint en cada request funcional del sistema integrado.

---

## 3. Webhook de Cambios de Autorizacion

### Evento

`POST /api/sso/webhooks/authorization-updated`

**Quien lo expone:** sistema integrado  
**Quien lo consume:** SSO central (emisor)

**Descripcion:**  
El SSO envia este webhook cuando cambian elementos de autorizacion, incluyendo:

* permisos de rol
* asignaciones de usuario (estado, roles, permisos, teams)

**Headers esperados:**

* `X-Secret` - Clave secreta compartida
* `X-Event` - `authorization.updated`
* `X-Request-Id` - Idempotencia y trazabilidad

**Payload de ejemplo:**

```json
{
    "event": "authorization.updated",
    "occurred_at": "2026-04-22T12:05:00Z",
    "request_id": "b7f9d8f4-6d0d-4f1d-a7d3-9b3e2d8f1201",
    "changes": [
        {
            "change_scope": "role_permissions",
            "operation": "replace",
            "role": "academico.admin",
            "data": {
                "permissions": [
                    "academico.students.view",
                    "academico.students.edit",
                    "academico.teachers.view"
                ]
            }
        },
        {
            "change_scope": "user_assignments",
            "operation": "replace",
            "user_id": 456,
            "data": {
                "is_active": true,
                "roles": [
                    "academico.teacher"
                ],
                "permissions": [
                    "academico.grades.view"
                ],
                "teams": [
                    {
                        "slug": "secundaria"
                    }
                ]
            }
        }
    ]
}
```

**Comportamiento esperado del sistema integrado:**

1. Validar `X-Secret`
2. Validar `X-Event`
3. Controlar idempotencia con `X-Request-Id`
4. Actualizar snapshot local de roles/permisos/teams
5. Registrar log tecnico del evento

Nota: este webhook es el mecanismo principal de sincronizacion de roles y permisos.

---

## 4. Endpoints Opcionales de Catalogo Global

Estos endpoints se usan para sincronizacion administrativa o correccion por cron/manual, no para autorizacion por request.

### `/api/roles`

**Metodo:** GET  
**Descripcion:**  
Devuelve roles definidos en el SSO con sus permisos asociados.

**Respuesta:**

```json
[
    {
        "name": "academico.admin",
        "permissions": [
            "academico.students.view",
            "academico.students.create"
        ]
    }
]
```

---

### `/api/permissions`

**Metodo:** GET  
**Descripcion:**  
Lista todos los permisos definidos en el SSO.

**Respuesta:**

```json
[
    "academico.students.view",
    "academico.students.create",
    "rrhh.employees.approve"
]
```

---

### `/api/teams`

**Metodo:** GET  
**Descripcion:**  
Lista todos los teams definidos en el SSO.

**Respuesta:**

```json
[
    {
        "name": "HHC",
        "slug": "hhc"
    },
    {
        "name": "COVAO Dirno",
        "slug": "covao-diurno"
    }
]
```

---

## 5. Auditoria y Seguridad

### `/api/login-logs`

**Metodo:** GET  
**Descripcion:**  
Permite consultar logs de login para auditoria.

**Headers:**  
`Authorization: Bearer <access_token>`

**Respuesta:**

```json
[
    {
        "user_id": 123,
        "ip_address": "192.168.1.10",
        "logged_at": "2026-02-16T12:00:00Z"
    }
]
```

---

# Base de Datos del Sistema Integrado

## Obligatorio

* user_profiles
* roles
* permissions
* user_roles
* role_permissions

## Opcional

* user_permissions
* teams
* team_user
* tablas del dominio

---

# Seguridad

* No almacenar contrasenas
* No emitir tokens propios de autenticacion federada
* Validar expiracion y vigencia de token
* Verificar `is_active` del usuario
* Validar firma/secreto de webhook
* Forzar HTTPS
* Mantener logs de sincronizacion y webhook

---

# Reglas de Diseno para Sistemas Integrados

* El sistema integrado autentica contra SSO y autoriza localmente.
* En el login inicial solo se obtienen usuario y teams via `/api/me`.
* El snapshot local es obligatorio para continuidad operativa.
* Roles y permisos deben mantenerse por webhook y reconciliarse por cron/manual.
* Si falla webhook, cron/manual debe corregir.
* Si falla SSO temporalmente, el sistema puede seguir operando segun politica de riesgo definida.

---

# Conclusión Arquitectonica

El SSO central es la fuente de verdad, pero no debe convertirse en cuello de botella operativo.

La integracion correcta para sistemas integrados es:

* login centralizado
* snapshot local de autorizacion
* webhook para cambios
* sincronizacion correctiva por cron/manual

Este enfoque mejora rendimiento, resiliencia y estabilidad en produccion.
