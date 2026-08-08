# NoSIM — Web Services

Implementación en PHP (compatible con XAMPP e InfinityFree) de los Web Services descritos en el reporte de práctica de NoSIM: una plataforma de mensajería en tiempo real que elimina la dependencia del número de celular, usando correo electrónico + tokens JWT.

Este repositorio cubre los dos puntos principales del reporte:

## 1. Web Services de terceros (`backend/services/`, `backend/utils/`)

| Servicio | Archivo | Función |
|---|---|---|
| Firebase Authentication (Google Sign-In) | `services/FirebaseAuthService.php` | Verifica server-side el idToken que el navegador obtiene al iniciar sesión con Google. |
| Firebase Cloud Messaging (FCM) | `services/FCMService.php` | Envía notificaciones push (API HTTP v1) cuando el destinatario no tiene el WebSocket activo. |
| Cloudinary (Cloud Storage / CDN) | `services/CloudinaryService.php` | Sube fotos, documentos y notas de voz, devolviendo solo la URL pública (persistencia ligera). |
| Google reCAPTCHA | `utils/CaptchaVerifier.php` | Verifica server-side que quien se registra/inicia sesión no es un bot. |

Todos se comunican mediante el **patrón de intermediario (server-to-server)**: el cliente web nunca llama directamente a estas APIs con credenciales secretas, solo el backend PHP lo hace (usando la Service Account de Firebase o la clave secreta de reCAPTCHA), tras validar lo que corresponda del lado del cliente.

## 2. Web Services propios (`backend/controllers/`, `backend/core/`)

API RESTful stateless, en formato JSON:

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/api/salud` | Diagnóstico: confirma que el backend conecta con MySQL |
| POST | `/api/auth/registro` | Registro de usuario (password con bcrypt, cost=10). Requiere `captchaToken`. |
| POST | `/api/auth/login` | Login, devuelve `accessToken` + `refreshToken`. Requiere `captchaToken`. |
| POST | `/api/auth/google` | Login/registro automático vía Google (recibe el `idToken` de Firebase Auth). |
| POST | `/api/auth/refrescar` | Renueva el access token sin re-loguear |
| POST | `/api/auth/token-fcm` | Guarda el token de dispositivo FCM del usuario autenticado |
| GET | `/api/usuarios/buscar?q=texto` | Busca usuarios por nombre o correo |
| POST | `/api/mensajes/enviar` | Envía un mensaje (sanitizado) y dispara FCM/Cloudinary si aplica |
| GET | `/api/conversaciones` | Lista las conversaciones del usuario autenticado (sidebar) |
| GET | `/api/conversaciones/{id}` | Historial de una conversación (con verificación anti-IDOR) |

### Mecanismos de seguridad implementados

- **JWT (HS256)** con expiración corta y refresh token.
- **Bcrypt** con salt automático para contraseñas.
- **Sanitización XSS** (`htmlspecialchars` + `strip_tags`) antes de guardar mensajes.
- **Consultas preparadas (PDO)** en cada query: cero concatenación de SQL, inmune a inyección SQL.
- **Prevención de Mass Assignment**: solo se procesan los campos permitidos.
- **Prevención de IDOR**: se valida que el usuario pertenezca a la conversación solicitada.
- **CORS estricto** limitado al dominio del frontend.
- **Rate limiting** básico sobre `/api/auth/login`.
- **Captcha (reCAPTCHA v2)** verificado server-side antes de crear cuentas o iniciar sesión.
- **Verificación server-side del token de Google**: nunca se confía en el correo/nombre que el navegador podría alterar.
- **Conexión Singleton a MySQL vía PDO** (`backend/config/DatabaseConnection.php`) — solo usa la extensión `pdo_mysql`, que viene integrada en PHP y funciona en cualquier hosting, incluido el compartido.
- **Variables de entorno (`.env`)** fuera de la carpeta pública para las credenciales de MySQL, Firebase, reCAPTCHA y Cloudinary.

## Base de datos (MySQL)

El esquema completo (3 tablas: `usuarios`, `conversaciones`, `mensajes`, con sus llaves foráneas e índices) está en `backend/database/init-db.sql`. Ábrelo y pégalo en phpMyAdmin — funciona igual en XAMPP local que en InfinityFree.

## Configurar Firebase y reCAPTCHA (backend real)

1. **Service Account de Firebase** (para FCM y para verificar Google Sign-In): Firebase Console → ⚙️ Configuración del proyecto → Cuentas de servicio → *Generar nueva clave privada*. Guarda el JSON descargado en `backend/config/firebase-credentials.json` (esa ruta ya está en `.gitignore`, nunca la subas a GitHub) y apunta `FIREBASE_CREDENTIALS_PATH` en tu `.env` a ese archivo.
2. **reCAPTCHA**: crea tu propio par sitekey/secret en https://www.google.com/recaptcha/admin (tipo reCAPTCHA v2 "Casilla de verificación"), pon el *secret* en `RECAPTCHA_SECRET_KEY` en tu `.env`, y reemplaza el `data-sitekey` de `index.html` con tu *sitekey* real.
3. El `firebaseConfig` que ya está en `js/script.js` (apiKey, authDomain, etc.) es la configuración pública del lado del cliente — esa sí puede vivir en el código fuente sin problema, es distinta de la Service Account.

## Requisitos

- PHP 8+ con las extensiones `pdo_mysql`, `openssl`, `sodium` (todas vienen integradas de fábrica en XAMPP e InfinityFree, no hay que instalar nada aparte).
- MySQL/MariaDB.
- Composer (solo para instalar en tu computadora — ver más abajo por qué).

## Instalación local (XAMPP)

```bash
git clone <URL_DE_TU_REPOSITORIO>
cd nosim-webservices
composer install
cp .env.example .env
# Editar .env con tus credenciales de MySQL, Firebase, reCAPTCHA y Cloudinary
```

Coloca la carpeta completa del proyecto dentro de `htdocs` de XAMPP (no hace falta Virtual Host ni cambiar el `DocumentRoot`). El frontend se abre como `http://localhost/<carpeta>/index.html`, y ese mismo `index.html` habla con la API en `http://localhost/<carpeta>/backend/public/api/...` — ambos viven bajo el mismo dominio, así que no hay problemas de CORS.

Para comprobar que el backend y MySQL están conectados sin pasar por todo el flujo de login, abre directamente en el navegador:
```
http://localhost/<carpeta>/backend/public/api/salud
```

## Desplegar en InfinityFree (hosting gratuito, accesible desde internet)

InfinityFree no da acceso SSH/terminal, así que Composer **no se corre ahí** — se corre en tu computadora, y subes la carpeta `vendor/` ya lista junto con todo lo demás.

1. **Corre `composer install` en tu computadora** (si no lo has hecho ya). Esto genera la carpeta `vendor/`.
2. **Crea la base de datos MySQL** en InfinityFree: Panel de control → *MySQL Databases* → crea una base nueva. Te va a dar 4 datos: host (algo como `sqlXXX.infinityfree.com`), nombre de la base (con prefijo tipo `if0_XXXXX_nosim`), usuario y contraseña.
3. **Carga el esquema**: desde el panel de MySQL Databases, entra a phpMyAdmin, selecciona tu base, ve a la pestaña *SQL*, y pega el contenido de `backend/database/init-db.sql`.
4. **Edita tu `.env` real** con esos 4 datos de MySQL (`MYSQL_HOST`, `MYSQL_DB`, `MYSQL_USER`, `MYSQL_PASS`) y tus credenciales de Firebase/reCAPTCHA/Cloudinary.
5. **Sube todo el proyecto** (incluyendo `vendor/` y tu `.env` real) a la carpeta `htdocs` de tu cuenta de InfinityFree, usando el **File Manager** del panel o un cliente FTP (los datos de conexión FTP están en *FTP Details* del panel). La estructura debe quedar igual que en tu XAMPP: `htdocs/backend/`, `htdocs/css/`, `htdocs/js/`, `htdocs/index.html`, etc.
6. **Prueba**: abre `https://tudominio.infinityfree.page/backend/public/api/salud` primero — si conecta, sigue con `https://tudominio.infinityfree.page/index.html`.
7. **Autoriza tu dominio real** en reCAPTCHA (google.com/recaptcha/admin) y en Firebase (Authentication → Settings → Authorized domains), igual que hicimos antes con el dominio de ngrok.

⚠️ InfinityFree puede tardar hasta 72 horas en propagar un dominio nuevo (mensaje que probablemente ya viste en tu panel) — si algo no carga de inmediato, dale tiempo antes de asumir que algo está mal configurado.

## Estructura del proyecto

```
nosim-webservices/
├── backend/                      # Todo el lado servidor (PHP + MySQL)
│   ├── config/
│   │   └── DatabaseConnection.php   # Singleton MySQL (PDO)
│   ├── core/
│   │   ├── JWT.php                  # Emisión/validación de tokens
│   │   ├── Request.php              # Helper de request/response JSON
│   │   └── Router.php               # Enrutador REST
│   ├── controllers/
│   │   ├── AuthController.php       # registro, login, login con Google, refrescar, token FCM
│   │   ├── MensajeController.php
│   │   ├── ConversacionController.php
│   │   ├── UsuarioController.php    # búsqueda de usuarios
│   │   └── SaludController.php      # diagnóstico: /api/salud
│   ├── services/                    # Web Services de terceros
│   │   ├── FirebaseAuthService.php  # Verifica el idToken de Google Sign-In
│   │   ├── FCMService.php
│   │   └── CloudinaryService.php
│   ├── middleware/
│   │   └── AuthMiddleware.php
│   ├── utils/
│   │   ├── Sanitizer.php
│   │   └── CaptchaVerifier.php      # Verifica el token de reCAPTCHA
│   ├── database/
│   │   └── init-db.sql              # Esquema MySQL (tablas + índices + llaves foráneas)
│   ├── logs/
│   │   └── php-error.log            # Errores de PHP (se genera solo)
│   └── public/
│       ├── index.php                # Punto de entrada del backend real
│       └── .htaccess
├── css/                           # Lado frontend
│   └── style.css                # Estilos del demo standalone
├── js/
│   └── script.js                # Lógica del demo standalone + Google Sign-In real
├── index.html                   # Demo funcional (habla con backend/public vía fetch)
├── .env
├── .env.example
├── composer.json
└── composer.lock
```

## Autor

Proyecto académico — NOSIM.
