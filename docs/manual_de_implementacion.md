# Sistema Web de Gestión y Trazabilidad Productiva – Caso Kotoduo (ES3)

## 1. Estructura del Proyecto
```text
kotoduo_es3/
├── .htaccess               # Protección contra listado de directorios y acceso a archivos .sql
├── config/
│   └── database.php        # Conexión PDO real (emulación desactivada) a MariaDB/MySQL
├── includes/
│   └── security.php        # Sesiones HttpOnly/SameSite, CSRF Token, RBAC, XSS escape y Auditoría
├── api/
│   ├── auth.php            # Login con Bcrypt (cost 12), bloqueo por fuerza bruta (5 intentos) y Logout
│   ├── ordenes.php         # CRUD y flujo de estados (crear OT con ruta, aprobar diseño, avanzar etapa, entregas)
│   ├── insumos.php         # Alertas de faltante de insumos, reposición (ADMIN) y registro en bitácora
│   └── usuarios.php        # CRUD de usuarios y roles para perfil ADMIN
├── public/
│   └── index.html          # Interfaz operativa Mobile-First conectada a la API REST real
├── uploads/
│   └── disenos/            # Directorio previsto para archivos de diseño (.EMB, .AI, .PDF)
└── sql/
    └── kotoduo_db.sql      # Script DDL + DML (3FN) con entidades corregidas y datos de prueba
```

## 2. Procedimiento Reproducible de Puesta en Marcha (Criterio 3.1.4)

### Opción A: Entorno Local (XAMPP / Laragon en PHP 8.4 + MariaDB)
1. Copiar la carpeta `kotoduo_es3` dentro de `htdocs` (XAMPP) o `www` (Laragon).
2. Iniciar los servicios **Apache** y **MySQL / MariaDB** (verificando entorno **PHP 8.4**).
3. Abrir **phpMyAdmin** (`http://localhost/phpmyadmin`), ir a la pestaña **Importar** y ejecutar el archivo `sql/kotoduo_db.sql`.
4. Verificar credenciales en `config/database.php` (por defecto `host: 127.0.0.1`, `db: kotoduo_taller`, `user: root`, `pass: ''`).
5. Abrir en el navegador: `http://localhost/kotoduo_es3/public/index.html`.

### Opción B: Despliegue Web en Hosting (InfinityFree) / Entorno LAMP
1. Subir los archivos del proyecto (`api/`, `config/`, `includes/`, `public/`, `sql/`, `.htaccess`) conservando rutas relativas.
2. Importar `sql/kotoduo_db.sql` en la base de datos MariaDB/MySQL del entorno y configurar los parámetros de conexión en `config/database.php`.
3. Verificar que las extensiones de PHP (`pdo_mysql`, `json`, `mbstring`) estén habilitadas y acceder desde el navegador (en demostración: `https://kotoduo-taller.gt.tc/`).

### Opción C: Despliegue en Servidor Cloud (AWS EC2 Amazon Linux 2023 + LAMP)
1. Instalar paquetes base:
   ```bash
   sudo dnf update -y
   sudo dnf install -y httpd php php-mysqlnd php-json mariadb105-server
   sudo systemctl enable --now httpd mariadb
   ```
2. Crear la base de datos e importar el esquema:
   ```bash
   sudo mysql -u root < /var/www/html/kotoduo_es3/sql/kotoduo_db.sql
   ```
3. Configurar permisos de carpeta de diseños:
   ```bash
   sudo chown -R apache:apache /var/www/html/kotoduo_es3/uploads
   sudo chmod -R 755 /var/www/html/kotoduo_es3
   ```
4. Acceder vía navegador a `http://<IP_ELASTICA_EC2>/kotoduo_es3/public/index.html`.

## 3. Usuarios de Prueba Precargados (Contraseña común: `Kotoduo2026!`)
- **Supervisor / Admin:** `rene@kotoduo.cl` (Acceso total: crear OT, aprobar arte, avanzar etapas, alertar y reponer insumos, gestionar entregas y administrar usuarios/roles).
- **Coordinadora Diseño:** `bianca@kotoduo.cl` (Aprobación digital de artes con firma SHA-256 y alertas de insumos).
- **Operario Sublimación:** `sublimacion@kotoduo.cl` (Avance de órdenes del área `SUBLIMACION` con diseño aprobado y alertas de insumos).
- **Operario Bordado:** `bordado@kotoduo.cl` (Avance de órdenes del área `BORDADO` y alertas de insumos).
- **Vendedor Comercial:** `ventas@kotoduo.cl` (Ingreso de nuevas órdenes de trabajo, consulta de avances y marcado/filtro de órdenes entregadas).
