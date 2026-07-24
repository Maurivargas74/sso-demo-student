# Guía de Integración para Sistemas Clientes

Documento orientado a equipos que necesitan conectar una aplicación cliente con el SSO de esta plataforma. Incluye el flujo OAuth2, autenticación directa por API, endpoints de perfil (`/me/*`), sincronización de RBAC (`/sso/sync` y `/sso/sync/snapshot`), webhooks y manejo de errores.

---

## 1. Información General

### 1.1 URL Base

| Entorno | URL                                  |
| ------- | ------------------------------------ |
| Local   | `https://sso-demo.test`              |
| Producción | Configurada en `APP_URL` del servidor |

Todas las rutas de la API están bajo el prefijo `/api`. Las rutas OAuth de Passport están bajo `/oauth`.

### 1.2 Tipo de Contenido

Todas las peticiones y respuestas usan:

```http
Content-Type: application/json
Accept: application/json
```

### 1.3 Modelo de Permisos

Los permisos siguen el formato:

```text
{system_prefix}.{modulo}.{accion}
```

Ejemplos:

```text
academico.cursos.ver
academico.alumnos.editar
finanzas.facturas.eliminar
```

El `system_prefix` se configura al crear el cliente OAuth y permite que cada sistema cliente solo reciba la información RBAC que le corresponde.

---

## 2. Registro del Cliente OAuth

Antes de integrarse, un administrador debe crear un cliente OAuth desde el panel de administración:

```text
/admin/oauth-clients
```

Campos requeridos:

| Campo           | Descripción                                                                     |
| --------------- | ------------------------------------------------------------------------------- |
| `name`          | Nombre descriptivo del sistema cliente.                                         |
| `system_prefix` | Prefijo de permisos (ej: `academico`). Debe coincidir con `^[a-z0-9]+(\.[a-z0-9]+)*$`. |
| `redirect_uris` | Lista de URLs de callback válidas, una por línea.                               |
| `webhook_url`   | URL opcional para recibir notificaciones de cambios RBAC.                       |

> Al configurar un `webhook_url`, el sistema genera automáticamente un `webhook_secret` independiente del `client_secret`. Este `webhook_secret` se almacena hasheado en la base de datos y solo se muestra al crear o regenerar el cliente.

Al guardar se generan:

- `client_id` (UUID)
- `client_secret` (se muestra una sola vez en pantalla)
- `webhook_secret` (solo si se configuró `webhook_url`; se muestra una sola vez en pantalla)

> **Importante**: El `client_secret` se almacena hasheado en la base de datos. Si se pierde, debe regenerarse el cliente.

---

## 3. Flujo OAuth2: Authorization Code Grant

Este flujo es el mecanismo principal para que una aplicación de terceros obtenga un token de acceso en nombre de un usuario.

### 3.1 Paso 1: Redirigir al Usuario al SSO

La aplicación cliente redirige al navegador del usuario a:

```http
GET /oauth/authorize
```

Parámetros de query:

| Parámetro       | Requerido | Descripción                                                                       |
| --------------- | --------- | --------------------------------------------------------------------------------- |
| `client_id`     | Sí        | UUID del cliente OAuth registrado.                                                |
| `redirect_uri`  | Sí        | URL de callback previamente registrada.                                           |
| `response_type` | Sí        | Debe ser `code`.                                                                  |
| `scope`         | Recomendado | Lista de scopes separados por espacio (ver sección 3.4).                         |
| `state`         | Recomendado | Valor aleatorio para prevenir ataques CSRF. Se devuelve sin modificar.            |

Ejemplo:

```http
GET https://sso-demo.test/oauth/authorize
  ?client_id=9c4b7c8e-1234-5678-90ab-cdef12345678
  &redirect_uri=https://cliente.test/auth/callback
  &response_type=code
  &scope=read-profile+read-teams+read-roles
  &state=abc123xyz
```

### 3.2 Paso 2: Autenticación y Consentimiento del Usuario

1. Si el usuario no tiene sesión web activa, se le presenta el formulario de login.
2. Se muestra una pantalla de consentimiento con los scopes solicitados.
3. El usuario autoriza o cancela el acceso.

Si el usuario cancela, el SSO redirige a:

```http
GET https://cliente.test/auth/callback?error=access_denied&state=abc123xyz
```

### 3.3 Paso 3: Intercambiar el Código por un Token

Si el usuario autoriza, el SSO redirige a:

```http
GET https://cliente.test/auth/callback?code=DEF123ABC456&state=abc123xyz
```

La aplicación cliente debe intercambiar el `code` por un access token:

```http
POST /oauth/token
Content-Type: application/json
```

Body:

```json
{
  "grant_type": "authorization_code",
  "client_id": "9c4b7c8e-1234-5678-90ab-cdef12345678",
  "client_secret": "supersecreto",
  "redirect_uri": "https://cliente.test/auth/callback",
  "code": "DEF123ABC456"
}
```

Respuesta exitosa (`200 OK`):

```json
{
  "token_type": "Bearer",
  "expires_in": 1296000,
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9...",
  "refresh_token": "def50200abc123..."
}
```

Los access tokens expiran en **15 días** y los refresh tokens en **30 días**.

### 3.4 Scopes Disponibles

| Scope           | Descripción                                             | Endpoints habilitados              |
| --------------- | ------------------------------------------------------- | ---------------------------------- |
| `read-profile`  | Leer información básica del perfil.                     | `GET /api/me`                      |
| `read-teams`    | Leer equipos a los que pertenece el usuario.            | `GET /api/me/teams`                |
| `read-roles`    | Leer roles y permisos del usuario en el equipo actual.  | `GET /api/me/roles`, `/api/me/permissions` |
| `manage-rbac`   | Gestionar roles, permisos y asignaciones de equipos.    | Uso administrativo (web).          |

> **Nota**: Actualmente los endpoints `/me/*` no rechazan peticiones por scopes ausentes, pero se recomienda solicitar los scopes apropiados para mantener compatibilidad futura.

### 3.5 Refrescar el Access Token

```http
POST /oauth/token
Content-Type: application/json
```

Body:

```json
{
  "grant_type": "refresh_token",
  "client_id": "9c4b7c8e-1234-5678-90ab-cdef12345678",
  "client_secret": "supersecreto",
  "refresh_token": "def50200abc123..."
}
```

Respuesta exitosa (`200 OK`):

```json
{
  "token_type": "Bearer",
  "expires_in": 1296000,
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9...",
  "refresh_token": "ghi678def901..."
}
```

---

## 4. Autenticación de Requests Autenticados

Todos los endpoints protegidos requieren el header:

```http
Authorization: Bearer {access_token}
```

Ejemplo:

```http
GET /api/me
Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9...
Accept: application/json
```

---

## 5. Endpoints `/me/*`

Estos endpoints devuelven información del usuario autenticado. Requieren un token de usuario válido.

### 5.1 Perfil del Usuario

```http
GET /api/me
```

Respuesta exitosa (`200 OK`):

```json
{
  "data": {
    "id": "9c4b7c8e-1111-2222-3333-444444444444",
    "name": "Juan Pérez",
    "email": "usuario@ejemplo.com",
    "is_active": true,
    "created_at": "2026-01-15T10:30:00+00:00",
    "updated_at": "2026-06-20T14:22:00+00:00"
  }
}
```

### 5.2 Teams del Usuario

```http
GET /api/me/teams
```

Respuesta exitosa (`200 OK`):

```json
{
  "data": [
    {
      "name": "Equipo de Desarrollo",
      "slug": "desarrollo"
    },
    {
      "name": "Equipo de Ventas",
      "slug": "ventas"
    }
  ]
}
```

### 5.3 Roles del Usuario en el Team Actual

```http
GET /api/me/roles
```

El equipo actual se resuelve de la siguiente forma:

1. Si existe `current_team_id` en la sesión del usuario, se usa ese equipo.
2. Si no, se usa el primer equipo al que pertenece el usuario.

> **Importante**: Para cambiar el equipo actual desde una aplicación cliente, usar `POST /api/me/switch-team`. En aplicaciones stateless que no mantengan la cookie de sesión, los roles y permisos se devuelven respecto al primer equipo del usuario.

Respuesta exitosa (`200 OK`):

```json
{
  "data": {
    "team": "desarrollo",
    "team_name": "Equipo de Desarrollo",
    "roles": [
      {
        "name": "academico.admin",
        "guard_name": "web",
        "team": "desarrollo",
        "permissions": [
          "academico.cursos.ver",
          "academico.cursos.editar"
        ]
      }
    ]
  }
}
```

Si el usuario no tiene team:

```json
{
  "message": "No team context available",
  "data": []
}
```

### 5.4 Permisos del Usuario en el Team Actual

```http
GET /api/me/permissions
```

Respuesta exitosa (`200 OK`):

```json
{
  "data": {
    "team": "desarrollo",
    "team_name": "Equipo de Desarrollo",
    "permissions": [
      "academico.cursos.ver",
      "academico.cursos.editar",
      "academico.alumnos.ver"
    ]
  }
}
```

Si el usuario no tiene team:

```json
{
  "message": "No team context available",
  "data": []
}
```

### 5.5 Cambiar el Team Actual

```http
POST /api/me/switch-team
```

Cambia el equipo activo del usuario autenticado. El nuevo equipo se almacena en la sesión como `current_team_id`, por lo que las siguientes peticiones a `/api/me/roles` y `/api/me/permissions` devolverán la información correspondiente al equipo seleccionado. El cliente debe mantener y reenviar la cookie de sesión que devuelve el SSO para que el cambio persista entre requests.

Body:

```json
{
  "team_slug": "ventas"
}
```

Respuesta exitosa (`200 OK`):

```json
{
  "message": "Team switched successfully.",
  "data": {
    "team": "ventas",
    "team_name": "Equipo de Ventas"
  }
}
```

Errores posibles:

- `team_slug` no enviado o no existe: `422 Unprocessable Entity`.
- Usuario no pertenece al equipo o el equipo no está activo: `403 Forbidden`.

```json
{
  "message": "User does not belong to the specified team.",
  "error": "team_access_denied"
}
```

---

## 6. Endpoints de Sincronización SSO

Estos endpoints están diseñados para que los sistemas clientes sincronicen roles, permisos, equipos y asignaciones. Se autentican con **Client Credentials** enviados en headers personalizados.

### 6.1 Autenticación

Todas las peticiones a `/api/sso/*` requieren:

```http
X-Client-Id: {client_id}
X-Client-Secret: {client_secret}
```

No se usa el header `Authorization: Bearer`. El middleware valida el `client_id` y el `client_secret` contra la tabla `oauth_clients`.

Errores de autenticación:

- Faltan credenciales: `401 Unauthorized`

```json
{
  "error": "Missing client credentials."
}
```

- Credenciales inválidas: `401 Unauthorized`

```json
{
  "error": "Invalid client credentials."
}
```

### 6.2 Sync Incremental: `/api/sso/sync`

Devuelve los cambios RBAC ocurridos en un rango de fechas. Útil para sincronizaciones periódicas.

```http
GET /api/sso/sync?from=2026-06-01T00:00:00Z&to=2026-06-30T23:59:59Z
X-Client-Id: {client_id}
X-Client-Secret: {client_secret}
```

Parámetros de query:

| Parámetro | Requerido | Descripción                          |
| --------- | --------- | ------------------------------------ |
| `from`    | Sí        | Fecha inicial (ISO 8601).            |
| `to`      | Sí        | Fecha final, debe ser posterior a `from`. |

Respuesta exitosa (`200 OK`):

```json
{
  "from": "2026-06-01T00:00:00Z",
  "to": "2026-06-30T23:59:59Z",
  "changes": [
    {
      "change_scope": "permission",
      "operation": "create",
      "entity_type": "Spatie\\Permission\\Models\\Permission",
      "entity_name": "academico.cursos.ver",
      "old_values": null,
      "new_values": null,
      "changed_at": "2026-06-10T14:30:00+00:00",
      "name": "academico.cursos.ver"
    },
    {
      "change_scope": "role_permission",
      "operation": "replace",
      "entity_type": "Spatie\\Permission\\Models\\Role",
      "entity_name": "academico.editor",
      "old_values": null,
      "new_values": null,
      "changed_at": "2026-06-10T15:00:00+00:00",
      "role": "academico.editor",
      "old_permissions": ["academico.cursos.ver"],
      "new_permissions": ["academico.cursos.ver", "academico.cursos.editar"]
    },
    {
      "change_scope": "user_role",
      "operation": "sync",
      "entity_type": "App\\Models\\User",
      "entity_name": "9c4b7c8e-1111-2222-3333-444444444444",
      "old_values": null,
      "new_values": null,
      "changed_at": "2026-06-11T09:15:00+00:00",
      "user": "9c4b7c8e-1111-2222-3333-444444444444",
      "is_active": true,
      "roles": ["academico.editor"]
    },
    {
      "change_scope": "team_user",
      "operation": "sync",
      "entity_type": "App\\Models\\User",
      "entity_name": "9c4b7c8e-1111-2222-3333-444444444444",
      "old_values": null,
      "new_values": null,
      "changed_at": "2026-06-11T09:15:00+00:00",
      "user": "9c4b7c8e-1111-2222-3333-444444444444",
      "teams": ["desarrollo", "ventas"]
    }
  ]
}
```

#### Glosario de `change_scope`

| Scope             | Significado                                                       |
| ----------------- | ----------------------------------------------------------------- |
| `permission`      | Creación, actualización o eliminación de un permiso.              |
| `role`            | Creación o eliminación de un rol.                                 |
| `role_permission` | Cambio en los permisos asignados a un rol.                        |
| `user_role`       | Cambio en los roles asignados a un usuario.                       |
| `user_permission` | Cambio en los permisos directos asignados a un usuario.           |
| `team_user`       | Cambio en la membresía de equipos de un usuario o cambio de equipo. |

> **Importante**: Estos `change_scope` son exclusivos del endpoint de sync. Los webhooks (seccion 8) usan una convencion distinta: `role_permissions`, `user_assignments`, `user_permissions`, `role`, `permission`. No mezclar nombres entre ambos canales.

#### Operaciones (`operation`)

- `create`
- `update`
- `delete`
- `attach`
- `detach`
- `sync`
- `replace`
- `import`

### 6.3 Sync Snapshot: `/api/sso/sync/snapshot`

Devuelve el estado completo actual de RBAC. Útil para la primera sincronización o para recuperarse de inconsistencias.

```http
GET /api/sso/sync/snapshot
X-Client-Id: {client_id}
X-Client-Secret: {client_secret}
```

Respuesta exitosa (`200 OK`):

```json
{
  "roles": [
    {
      "name": "academico.admin",
      "guard_name": "web",
      "team": "desarrollo",
      "permissions": [
        "academico.cursos.ver",
        "academico.cursos.editar",
        "academico.alumnos.ver"
      ]
    },
    {
      "name": "academico.editor",
      "guard_name": "web",
      "team": null,
      "permissions": [
        "academico.cursos.ver",
        "academico.cursos.editar"
      ]
    }
  ],
  "permissions": [
    "academico.cursos.ver",
    "academico.cursos.editar",
    "academico.alumnos.ver"
  ],
  "teams": [
    {
      "name": "Equipo de Desarrollo",
      "slug": "desarrollo"
    },
    {
      "name": "Equipo de Ventas",
      "slug": "ventas"
    }
  ],
  "role_has_permissions": [
    {
      "role": "academico.admin",
      "permission": "academico.cursos.ver"
    },
    {
      "role": "academico.admin",
      "permission": "academico.cursos.editar"
    }
  ],
  "model_has_permissions": [
    {
      "permission": "academico.alumnos.ver",
      "user": "9c4b7c8e-1111-2222-3333-444444444444",
      "team": "desarrollo"
    }
  ],
  "model_has_roles": [
    {
      "role": "academico.admin",
      "user": "9c4b7c8e-1111-2222-3333-444444444444",
      "team": "desarrollo"
    }
  ]
}
```

#### Descripción de Campos

| Campo                    | Descripción                                                                          |
| ------------------------ | ------------------------------------------------------------------------------------ |
| `roles`                  | Lista de roles con sus permisos filtrados.                                           |
| `permissions`            | Lista completa de permisos filtrados por `system_prefix`.                            |
| `teams`                  | Equipos activos.                                                                     |
| `role_has_permissions`   | Pivote que relaciona roles con permisos.                                             |
| `model_has_permissions`  | Permisos directos asignados a usuarios, con referencia al equipo.                    |
| `model_has_roles`        | Roles asignados a usuarios, con referencia al equipo.                                |

---

## 7. Filtrado por `system_prefix`

Todos los endpoints de sincronización aplican un filtrado automático basado en el `system_prefix` del cliente OAuth.

Comportamiento:

- Solo se incluyen permisos cuyo nombre comience con `{prefix}.`.
- Solo se incluyen roles que tengan al menos un permiso que comience con `{prefix}.`.
- En los cambios incrementales, solo se incluyen eventos que afecten permisos del prefijo.
- Cambios de equipos y asignaciones de roles siempre pasan el filtro.

Ejemplo: un cliente con `system_prefix = academico` no recibirá permisos de `finanzas`.

---

## 8. Webhooks

Los clientes OAuth pueden configurar una `webhook_url` para recibir notificaciones push cada vez que cambie el RBAC.

### 8.1 Cabeceras del Webhook

```http
POST {webhook_url}
Content-Type: application/json
X-Webhook-Secret: {webhook_secret}
X-Event: authorization.updated
X-Request-Id: 9c4b7c8e-aaaa-bbbb-cccc-dddddddddddd
```

### 8.2 Payload del Webhook

Estructura base:

```json
{
  "event": "authorization.updated",
  "occurred_at": "2026-06-11T09:15:00+00:00",
  "request_id": "9c4b7c8e-aaaa-bbbb-cccc-dddddddddddd",
  "changes": [
    // uno o mas objetos change (ver scopes abajo)
  ]
}
```

Cada elemento en `changes` tiene una estructura distinta segun su `change_scope`. Los scopes del webhook usan nombres en **plural** y difieren de los scopes del endpoint de sync (ver seccion 6.2).

#### Scopes del Webhook

**`role`** — Creacion o eliminacion de un rol:

```json
{
  "change_scope": "role",
  "operation": "create",
  "role": "academico.teacher"
}
```

**`permission`** — Creacion, actualizacion, eliminacion o importacion de permisos:

```json
{
  "change_scope": "permission",
  "operation": "create",
  "name": "academico.cursos.ver"
}
```

Para operaciones de importacion, el campo `names` contiene el listado completo de permisos creados:

```json
{
  "change_scope": "permission",
  "operation": "import",
  "names": ["academico.cursos.ver", "academico.cursos.editar"]
}
```

**`role_permissions`** — Cambio en los permisos asignados a un rol:

```json
{
  "change_scope": "role_permissions",
  "operation": "replace",
  "role": "academico.admin",
  "data": {
    "permissions": [
      "academico.cursos.ver",
      "academico.cursos.editar"
    ]
  }
}
```

**`user_assignments`** — Cambio en roles o teams de un usuario. Agrupa los scopes de sync `user_role` y `team_user`:

Roles del usuario modificados:

```json
{
  "change_scope": "user_assignments",
  "operation": "sync",
  "user": "9c4b7c8e-1111-2222-3333-444444444444",
  "data": {
    "is_active": true,
    "roles": ["academico.editor", "academico.revisor"]
  }
}
```

Teams del usuario modificados:

```json
{
  "change_scope": "user_assignments",
  "operation": "sync",
  "user": "9c4b7c8e-1111-2222-3333-444444444444",
  "data": {
    "teams": [
      { "slug": "desarrollo" },
      { "slug": "ventas" }
    ]
  }
}
```

**`user_permissions`** — Cambio en los permisos directos de un usuario:

```json
{
  "change_scope": "user_permissions",
  "operation": "sync",
  "user": "9c4b7c8e-1111-2222-3333-444444444444",
  "data": {
    "permissions": ["academico.cursos.ver"]
  }
}
```

#### Resumen de `change_scope` en Webhooks

| Scope              | Descripcion                                                      | Campos notables en `data`               |
| ------------------ | ---------------------------------------------------------------- | ---------------------------------------- |
| `role`             | Creacion o eliminacion de un rol.                                | `role` (top-level, no `data`)            |
| `permission`       | Creacion, actualizacion, eliminacion o importacion de permisos.  | `name` o `names` (top-level)             |
| `role_permissions` | Cambio en los permisos asignados a un rol.                       | `data.permissions`                       |
| `user_assignments` | Cambio en roles o teams de un usuario.                           | `data.roles`, `data.teams`, `data.is_active` |
| `user_permissions` | Cambio en los permisos directos de un usuario.                   | `data.permissions`                       |

> **Nota**: Los `change_scope` del webhook usan nombres en plural (`role_permissions`, `user_assignments`, `user_permissions`), mientras que los del endpoint de sync (`/api/sso/sync`) usan singular o convenciones distintas (`role_permission`, `user_role`, `team_user`). Ver seccion 6.2 para el glosario de scopes de sync.

### 8.3 Notas Importantes

- El webhook se envía de forma asíncrona mediante colas.
- El tiempo de espera es de **10 segundos**.
- Si el servidor receptor responde con error, se registra en logs pero no se reintenta automáticamente.
- El `system_prefix` del cliente también filtra los webhooks.

---

## 9. Manejo de Errores

### 9.1 Formatos de Error Generales

#### Token inválido o expirado

```http
HTTP/1.1 401 Unauthorized
```

```json
{
  "message": "Unauthenticated."
}
```

#### Validación fallida

```http
HTTP/1.1 422 Unprocessable Entity
```

```json
{
  "message": "The email field is required. (and 1 more error)",
  "errors": {
    "email": ["The email field is required."],
    "password": ["The password field is required."]
  }
}
```

#### Credenciales inválidas (login directo)

```http
HTTP/1.1 401 Unauthorized
```

```json
{
  "message": "Invalid credentials",
  "error": "Invalid credentials provided."
}
```

#### Usuario inactivo (login directo)

```http
HTTP/1.1 403 Forbidden
```

```json
{
  "message": "Account not active",
  "error": "User account is not active."
}
```

### 9.2 Errores de Sync

#### Faltan credenciales de cliente

```http
HTTP/1.1 401 Unauthorized
```

```json
{
  "error": "Missing client credentials."
}
```

#### Credenciales de cliente inválidas

```http
HTTP/1.1 401 Unauthorized
```

```json
{
  "error": "Invalid client credentials."
}
```

#### Parámetros de fecha inválidos

```http
HTTP/1.1 422 Unprocessable Entity
```

```json
{
  "message": "The from field is required. (and 1 more error)",
  "errors": {
    "from": ["The from field is required."],
    "to": ["The to field is required."]
  }
}
```

O si `to` no es posterior a `from`:

```json
{
  "message": "The to field must be a date after from.",
  "errors": {
    "to": ["The to field must be a date after from."]
  }
}
```

### 9.3 Resumen de Códigos HTTP

| Código | Significado                                                                 |
| ------ | --------------------------------------------------------------------------- |
| `200`  | Operación exitosa.                                                          |
| `201`  | Recurso creado (no aplica a endpoints descritos).                           |
| `302`  | Redirección OAuth (authorize/callback).                                     |
| `400`  | Solicitud malformada (OAuth).                                               |
| `401`  | No autenticado: token inválido, expirado o credenciales de cliente inválidas. |
| `403`  | Autenticado pero sin permisos o cuenta inactiva.                            |
| `422`  | Errores de validación.                                                      |
| `500`  | Error interno del servidor.                                                 |

---

## 10. Ejemplos de Uso

### 10.1 Flujo Completo OAuth2 con cURL

#### 1. Autorizar (navegador)

```text
https://sso-demo.test/oauth/authorize
  ?client_id=9c4b7c8e-1234-5678-90ab-cdef12345678
  &redirect_uri=https://cliente.test/auth/callback
  &response_type=code
  &scope=read-profile+read-teams+read-roles
  &state=abc123
```

#### 2. Intercambiar código

```bash
curl -X POST https://sso-demo.test/oauth/token \
  -H "Content-Type: application/json" \
  -d '{
    "grant_type": "authorization_code",
    "client_id": "9c4b7c8e-1234-5678-90ab-cdef12345678",
    "client_secret": "supersecreto",
    "redirect_uri": "https://cliente.test/auth/callback",
    "code": "DEF123ABC456"
  }'
```

#### 3. Usar token

```bash
curl https://sso-demo.test/api/me \
  -H "Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9..." \
  -H "Accept: application/json"
```

### 10.2 Sincronización Inicial

```bash
curl "https://sso-demo.test/api/sso/sync/snapshot" \
  -H "X-Client-Id: 9c4b7c8e-1234-5678-90ab-cdef12345678" \
  -H "X-Client-Secret: supersecreto" \
  -H "Accept: application/json"
```

### 10.3 Sincronización Incremental

```bash
curl "https://sso-demo.test/api/sso/sync?from=2026-06-01T00:00:00Z&to=2026-06-30T23:59:59Z" \
  -H "X-Client-Id: 9c4b7c8e-1234-5678-90ab-cdef12345678" \
  -H "X-Client-Secret: supersecreto" \
  -H "Accept: application/json"
```

---

## 11. Recomendaciones de Seguridad

1. **Almacenamiento de secretos**: El `client_secret` debe almacenarse en variables de entorno, nunca en repositorios de código.
2. **HTTPS**: Todas las comunicaciones deben usar HTTPS en producción.
3. **Validación de webhook**: Verifica el header `X-Webhook-Secret` en tu receptor de webhooks.
4. **Rotación de tokens**: Implementa la lógica de refresh token antes de que expire el access token.

---

## 12. Diagrama de Arquitectura (Resumen)

```text
┌─────────────────┐         redirect a /oauth/authorize          ┌──────────────┐
│  Cliente App    │ ───────────────────────────────────────────> │  SSO Web     │
│  (browser)      │                                              │  (login +    │
└─────────────────┘                                              │  consent)    │
        ^                                                        └──────┬───────┘
        │                                                               │
        │ callback con code                                             │
        └───────────────────────────────────────────────────────────────┘
                                    |
                                    v
                           POST /oauth/token
                                    |
                                    v
                           Access Token (Bearer)
                                    |
                    +---------------+---------------+
                    |                               |
                    v                               v
            GET /api/me/*                  GET /api/sso/sync
            (perfil usuario)               (client credentials)
                    |                               |
                    v                               v
            Sistema Cliente                  Sistema Cliente
```
