# ej-servers

Ejercicios de **servidor web + servidor de aplicaciones** con Docker Compose.

El ejercicio principal (`ej-appserver/`) monta un **libro de visitas** en PHP repartido en dos contenedores:
**Nginx** sirve la web y **PHP-FPM** ejecuta el código. Los mensajes se guardan en SQLite, dentro de un volumen de Docker.

---

## 🧠 Cómo funciona (la idea clave)

```
 Navegador
    │  http://localhost:8080
    ▼
┌──────────────────────┐   ¿es .php?   ┌──────────────────────┐
│  web  (Nginx)        │ ───────────▶ │  app  (PHP-FPM 8.3)   │
│  puerto 80 → 8080    │   FastCGI     │  puerto 9000          │
│  sirve .html directo │   app:9000    │  ejecuta index.php    │
└──────────────────────┘               └──────────┬───────────┘
                                                   │
                                          volumen "datos"
                                       /var/www/datos/libro.db
```

- **Nginx no sabe ejecutar PHP.** Si pides `estatico.html`, lo devuelve él solo. Si pides `index.php`, se lo pasa a PHP-FPM por **FastCGI** (puerto 9000).
- **PHP-FPM no habla HTTP.** Solo recibe peticiones FastCGI de Nginx, ejecuta el script y devuelve el HTML.
- **Los datos viven fuera del contenedor**, en el volumen `datos`. Por eso puedes borrar y recrear el contenedor de PHP sin perder los mensajes.

> 💡 Esto es justo lo que permite el ejercicio de actualizar PHP: cambias el contenedor de aplicaciones y **ni la web ni los datos se enteran**.

---

## 📁 Qué hace cada archivo

| Archivo | Para qué sirve |
|---|---|
| `ej-appserver/compose.yaml` | Define los dos servicios (`web` y `app`) y el volumen `datos`. |
| `ej-appserver/nginx.conf` | Configuración de Nginx: sirve estáticos y manda los `.php` a `app:9000`. |
| `ej-appserver/app/index.php` | El libro de visitas: crea la tabla, guarda mensajes y los lista. Muestra la versión de PHP y el contenedor que responde. |
| `ej-appserver/app/estatico.html` | Página que sirve Nginx **sin pasar por PHP** (para comparar). |

### Detalles importantes del `compose.yaml`

- `./app:/var/www/html:ro` → el código se monta **en los dos contenedores** (Nginx necesita ver los ficheros para saber si existen; PHP para ejecutarlos). `:ro` = solo lectura.
- `datos:/var/www/datos` → volumen con nombre donde vive `libro.db`. Solo lo monta `app`.
- `command: sh -c "chown ... && exec php-fpm"` → el volumen nuevo nace siendo de `root`, pero PHP-FPM se ejecuta como `www-data`. Sin este `chown`, PHP no podría escribir la base de datos.
- `ports: "8080:80"` → solo Nginx está expuesto. PHP-FPM **no** es accesible desde fuera.

### Detalles importantes del `nginx.conf`

```nginx
resolver 127.0.0.11 valid=10s;
set $servidor_aplicaciones app:9000;
fastcgi_pass $servidor_aplicaciones;
```

- `127.0.0.11` es el **DNS interno de Docker**.
- Al usar una **variable** en `fastcgi_pass`, Nginx vuelve a preguntar la IP de `app` cada 10 s.
- ⚠️ **Sin esto**, al recrear el contenedor de PHP (nueva IP), Nginx seguiría apuntando a la IP vieja y daría **502 Bad Gateway** hasta reiniciarlo.

---

## 🚀 Puesta en marcha

Requisitos: Docker y Docker Compose.

```bash
cd ej-appserver
docker compose up -d
docker compose ps
```

Abre:

- http://localhost:8080 → libro de visitas (pasa por PHP)
- http://localhost:8080/estatico.html → página estática (solo Nginx)

En el libro verás algo como:

```
Servidor web: nginx/1.27.x
Servidor de aplicaciones: PHP 8.3.10 · contenedor 3f2a9c1b7d4e
```

Escribe 2 o 3 mensajes para tener datos de prueba.

Para pararlo:

```bash
docker compose down        # para y borra contenedores, CONSERVA el volumen
docker compose down -v     # ⚠️ borra también el volumen (pierdes los mensajes)
```

---

## 🔄 Ejercicio: Actualizar PHP en un libro de visitas

### Objetivo

Pasar el servidor de aplicaciones de **PHP 8.3.10** a una versión más nueva **sin parar Nginx y sin perder los mensajes**.

### Pasos

**1. Anota el estado inicial**

```bash
docker compose ps
docker compose exec app php -v
```

Abre http://localhost:8080 y apunta: versión de PHP, ID del contenedor y los mensajes que hay.

**2. Cambia la imagen en `compose.yaml`**

```yaml
  app:
    image: php:8.4-fpm      # antes: php:8.3.10-fpm
```

> Puedes elegir otra versión. Consulta las etiquetas disponibles en Docker Hub (imagen oficial `php`, variantes `-fpm`).

**3. Descarga la imagen nueva**

```bash
docker compose pull app
```

**4. Recrea SOLO el servicio `app`**

```bash
docker compose up -d app
```

Compose detecta que la imagen ha cambiado, borra el contenedor viejo y crea uno nuevo. Nginx (`web`) **no se toca**.

**5. Comprueba el resultado**

```bash
docker compose ps                 # web sigue con el mismo tiempo "Up"; app es nuevo
docker compose exec app php -v    # nueva versión
```

Recarga http://localhost:8080:

- ✅ La versión de PHP ha cambiado.
- ✅ El **ID del contenedor** es distinto (es un contenedor nuevo).
- ✅ **Los mensajes siguen ahí** (están en el volumen, no en el contenedor).
- ✅ La web responde sin reiniciar Nginx (gracias al `resolver`).

**6. Escribe un mensaje nuevo** para confirmar que PHP nuevo puede escribir en la base de datos (el `chown` vuelve a ejecutarse al arrancar).

### Vuelta atrás (rollback)

Si algo falla, vuelve a poner `php:8.3.10-fpm` en el `compose.yaml` y repite:

```bash
docker compose up -d app
```

Los datos no se pierden porque el volumen es el mismo.

### Preguntas para comprobar que lo has entendido

1. ¿Por qué no se pierden los mensajes al borrar el contenedor `app`?
2. ¿Qué pasaría si `fastcgi_pass` apuntara directamente a `app:9000` sin variable ni `resolver`? Pruébalo: deberías ver un **502** tras actualizar, hasta hacer `docker compose restart web`.
3. ¿Por qué hace falta montar `./app` también en el contenedor de Nginx?
4. ¿Qué pasaría si ejecutaras `docker compose down -v` antes de actualizar?

---

## 🛠️ Comandos útiles

```bash
docker compose logs -f app            # ver errores de PHP
docker compose logs -f web            # ver accesos y errores de Nginx
docker compose exec app sh            # entrar al contenedor de PHP
docker volume ls                      # ver el volumen (ej-appserver_datos)
docker compose exec app ls -l /var/www/datos   # ver libro.db y su dueño
```

## ❗ Problemas típicos

| Síntoma | Causa probable |
|---|---|
| `502 Bad Gateway` | El contenedor `app` está caído o arrancando. Mira `docker compose logs app`. |
| Error `unable to open database file` | Permisos del volumen: falta el `chown` a `www-data`. |
| Han desaparecido los mensajes | Se ha borrado el volumen (`down -v`) o se ha cambiado su nombre. |
| El puerto 8080 está ocupado | Cambia `"8080:80"` por otro, por ejemplo `"8081:80"`. |
