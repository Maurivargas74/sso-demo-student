# DOCUMENTO DE ARQUITECTURA

## SSO Central + CMS Institucional Integrado (Multi-Institución con Teams)

# Visión General

## Objetivo

Construir una aplicación Laravel que incluya:

* Servidor SSO OAuth2 centralizado
* Separación por sub-instituciones usando Teams
* CMS para panel informativo institucional
* Relación opcional del contenido del CMS por institución
* Arquitectura limpia basada en:

```
Models → Services → Controllers
```

---

# Arquitectura General

```
Laravel Application
│
├── Core
│   ├── Models
│   ├── Services
│   ├── Controllers
│
├── Modules
│   ├── Auth (SSO + OAuth2)
│   ├── Team (Sub-instituciones)
│   └── CMS (Panel informativo con relación opcional a Team)
│
├── Infrastructure
│   ├── Providers
│   ├── Middleware
│   └── Repositories (opcional)
│
└── Database
```

---

# Arquitectura por Capas

## 1. MODELS (Dominio y relaciones)

Los Models solo representan datos y relaciones.

---

## Team (Sub-Institución)

```php
class Team extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'is_active'
    ];

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    public function pages()
    {
        return $this->hasMany(Page::class);
    }
}
```

---

## User

```php
class User extends Authenticatable
{
    use HasApiTokens, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active'
    ];

    public function teams()
    {
        return $this->belongsToMany(Team::class);
    }
}
```

> Spatie configurado con:

```php
'teams' => true,
'team_foreign_key' => 'team_id',
```

---

## Post

Relación opcional con institución. Si `team_id` es null, el contenido es global.

```php
class Post extends Model
{
    protected $fillable = [
        'team_id',
        'title',
        'slug',
        'content',
        'status',
        'published_at',
        'user_id'
    ];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class);
    }
}
```

---

## Page

Relación opcional con institución.

```php
class Page extends Model
{
    protected $fillable = [
        'team_id',
        'title',
        'slug',
        'content',
        'status'
    ];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
```

---

## LoginLog

```php
class LoginLog extends Model
{
    protected $fillable = [
        'user_id',
        'team_id',
        'ip_address',
        'user_agent',
        'logged_at'
    ];
}
```

---

# SERVICES (Lógica de Negocio)

Los Services contienen la lógica real del sistema.

---

## AuthService

Responsable de:

* Login
* Logout
* Emisión de tokens
* Registro de login
* Validación de usuario activo

```php
class AuthService
{
    public function login(array $credentials)
    {
        if (!Auth::attempt($credentials)) {
            throw new Exception('Invalid credentials');
        }

        $user = Auth::user();

        if (!$user->is_active) {
            throw new Exception('User inactive');
        }

        $token = $user->createToken('auth_token');

        return [
            'user' => $user,
            'token' => $token->accessToken
        ];
    }
}
```

---

## TeamService

```php
class TeamService
{
    public function switchTeam(User $user, Team $team)
    {
        if (!$user->teams->contains($team)) {
            throw new Exception('Unauthorized team');
        }

        session(['current_team_id' => $team->id]);
    }
}
```

---

## PostService

Soporta contenido institucional o global.

```php
class PostService
{
    public function create(array $data, User $user)
    {
        $data['team_id'] = $data['team_id'] ?? session('current_team_id');
        $data['user_id'] = $user->id;

        return Post::create($data);
    }

    public function publish(Post $post)
    {
        $post->update([
            'status' => 'published',
            'published_at' => now()
        ]);
    }
}
```

---

# CONTROLLERS (Capa de Entrada)

Los Controllers solo:

* Validan request
* Llaman Services
* Devuelven respuesta

---

## AuthController

```php
class AuthController extends Controller
{
    public function login(LoginRequest $request, AuthService $service)
    {
        return response()->json(
            $service->login($request->validated())
        );
    }
}
```

---

## PostController

```php
class PostController extends Controller
{
    public function store(PostRequest $request, PostService $service)
    {
        return $service->create(
            $request->validated(),
            auth()->user()
        );
    }
}
```

---

# Base de Datos Final

## Tablas Principales

### SSO

* users
* oauth_clients
* oauth_access_tokens
* oauth_refresh_tokens
* roles
* permissions
* model_has_roles
* role_has_permissions

### Teams

* teams
* team_user (pivot)

### CMS

* posts (team_id nullable)
* pages (team_id nullable)
* media

### Auditoría

* login_logs

---

# Flujo Completo del Sistema

## Login

1. Usuario entra al panel
2. AuthService valida
3. Passport genera token
4. LoginLog registra acceso
5. Usuario selecciona Team (opcional si trabajará con contenido institucional)
6. Sistema establece contexto

---

## Creación de Contenido

1. Usuario autenticado
2. Si el contenido es institucional, se usa team_id
3. Si el contenido es global, team_id es null
4. Middleware valida rol por Team cuando aplique
5. PostService guarda el contenido
6. Contenido aislado por sub-institución cuando tenga team_id

---

# Middleware Necesarios

## SetCurrentTeamMiddleware

```php
public function handle($request, Closure $next)
{
    if (session('current_team_id')) {
        app()->instance('currentTeam', Team::find(session('current_team_id')));
    }

    return $next($request);
}
```

---

# Seguridad

* Roles por Team (Spatie Teams)
* Usuario puede pertenecer a múltiples Teams
* Contenido puede ser global o institucional
* Datos filtrados por team_id cuando aplique
* Tokens revocables

---

# Estructura Final de Carpetas Base

```
app/
├── Models/
│   ├── User.php
│   ├── Team.php
│   ├── Post.php
│   └── Page.php
│
├── Services/
│   ├── AuthService.php
│   ├── TeamService.php
│   └── PostService.php
│
├── Http/
│   ├── Controllers/
│   │   ├── AuthController.php
│   │   ├── TeamController.php
│   │   └── PostController.php
│   │
│   ├── Middleware/
│   │   └── SetCurrentTeamMiddleware.php
```

---

# Endpoints y Rutas Principales del SSO Central

Esta sección define los endpoints que el SSO central debe exponer para permitir la integración de sistemas externos. La autorización en los sistemas integrados no se resuelve consultando al SSO por cada permiso en tiempo real, sino mediante un modelo híbrido:

* autenticación centralizada por OAuth2
* sincronización inicial de usuario, roles, permisos y teams
* webhook del SSO hacia los sistemas integrados cuando haya cambios en roles o permisos
* endpoint de sincronización para ejecución por cron o disparo manual

Con esto se evita dependencia excesiva del SSO en cada request del sistema integrado, se reduce latencia y no se satura la infraestructura.

---

## Modelo de Integración

### Flujo real

1. El usuario inicia sesión usando el SSO central
2. El sistema integrado obtiene el `access_token`
3. El backend del sistema integrado consulta una vez `/api/me` para bootstrap de sesión
4. El sistema integrado guarda localmente snapshot de usuario, roles, permisos y teams
5. Las autorizaciones de permisos normales se resuelven localmente
6. Si en el SSO cambian roles, permisos, teams o estado del usuario, el SSO envía un webhook al sistema integrado
7. Como respaldo, el sistema integrado puede ejecutar sincronización por cron o manual contra el SSO

---

## Datos que el Sistema Integrado Debe Mantener Localmente

Cada sistema integrado debe tener su propia copia local mínima para autorización:

* user_profiles
* roles
* permissions
* user_roles
* role_permissions
* user_permissions si existieran permisos directos
* team_user si aplica multi-institución

No se debe depender de una llamada remota al SSO para cada middleware, policy o gate. Eso es frágil, lento y escala mal.

---

## 1. Autenticación OAuth2

### `/oauth/authorize`

**Método:** GET  
**Descripción:**  
Endpoint para iniciar el flujo de autorización OAuth2. El navegador del usuario (frontend) redirige aquí para autenticación en el SSO y obtención de `authorization_code`.

**Parámetros:**

* `client_id` – Identificador del sistema integrado
* `redirect_uri` – URL a la que el SSO enviará el `authorization_code`
* `response_type` – Siempre `code`
* `scope` – Opcional
* `state` – Token para prevenir CSRF

**Respuesta:** Redirección al `redirect_uri` con `authorization_code` y `state`.

**Consumo:** redirección de navegador (frontend). No expone `client_secret`.

---

### `/oauth/token`

**Método:** POST  
**Descripción:**  
Endpoint para intercambiar `authorization_code` por `access_token`. Esta llamada la realiza exclusivamente el backend del sistema integrado.

**Parámetros:**

* `grant_type` – `authorization_code`
* `client_id` / `client_secret` – Solo backend
* `code` – Código de autorización
* `redirect_uri` – Debe coincidir con la de autorización

**Respuesta:**

```json
{
    "access_token": "string",
    "expires_in": 3600,
    "token_type": "Bearer"
}
```

**Consumo:** solo backend. El frontend no debe llamar este endpoint.

---

## 2. Consulta de Usuario Autenticado

### `/api/me`

**Método:** GET  
**Descripción:**  
Devuelve los datos del usuario autenticado junto con sus roles, permisos y teams efectivos. Esta llamada se usa para bootstrap de sesión y sincronización inicial, no para consultarla en cada request funcional del sistema integrado.

**Headers:**  
`Authorization: Bearer <access_token>`

**Respuesta:**

```json
{
    "id": 123,
    "name": "Juan Pérez",
    "email": "juan@example.com",
    "is_active": true,
    "teams": [
        { "id": 1, "name": "Institución A" },
        { "id": 2, "name": "Institución B" }
    ]
}
```

---

## 3. Webhook de Cambios desde el SSO

El SSO debe poder notificar a cada sistema integrado cuando ocurra un cambio relevante de autorización.

### Evento

`POST /api/sso/webhooks/authorization-updated`

**Quién lo expone:** el sistema integrado  
**Quién lo consume:** el SSO central como emisor

**Descripción:**  
El SSO envía este webhook cuando cambie cualquiera de estos elementos:

* roles del usuario
* permisos del usuario
* permisos del rol
* teams de un usuario

**Headers:**

* `X-Secret` – clave secreta de autenticación
* `X-Event` – `authorization.updated`
* `X-Request-Id` – idempotencia / trazabilidad

**Payload:**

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

1. valida la clave secreta
2. verifica idempotencia (opcional al inicio)
3. actualiza perfil local del usuario y roles
5. registra log del evento (opcional)

---

## 4. Endpoints Opcionales de Catálogo Global

Estos endpoints no son para autorización por request, sino para sincronización administrativa o catálogos globales.

### `/api/roles`

**Método:** GET  
**Descripción:**  
Devuelve los roles definidos en el SSO con sus permisos asociados.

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

**Método:** GET  
**Descripción:**  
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

**Método:** GET  
**Descripción:**  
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

## 5. Auditoría y Seguridad

### `/api/login-logs`

**Método:** GET  
**Descripción:**  
Permite consultar logs de login del usuario para auditoría.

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

## Reglas de Diseño para Sistemas Integrados

* El sistema integrado autentica contra el SSO, pero autoriza localmente.
* El sistema integrado debe persistir snapshot local de roles y permisos.
* Los cambios llegan por webhook desde el SSO.
* Debe existir sincronización correctiva por cron y manual.
* Si falla el webhook, el cron corrige.
* Si falla el SSO temporalmente, el sistema integrado puede seguir operando con su snapshot local según política definida.

---

## Conclusión Arquitectónica

El SSO central sigue siendo la fuente de verdad, pero no debe convertirse en un cuello de botella operativo. La forma correcta de integrarlo no es preguntarle permisos a cada rato, sino:

* login centralizado
* snapshot local de autorización
* webhook para cambios
* endpoint de sincronización para recuperación y consistencia

Eso hace que los sistemas integrados sean más rápidos, más estables y mucho menos propensos a explotar por tráfico innecesario o por caída temporal del SSO.
