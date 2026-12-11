# Kotoduo — Sistema de Gestión de Taller y Trazabilidad (ES3)

Aplicación web desarrollada como monolito modular en **PHP 8.4 (PDO)** y **MariaDB (3FN)** para el control de órdenes de trabajo, validación de diseño, etapas de producción, alertas de insumos y auditoría con trazabilidad en el taller **Kotoduo**.

## Arquitectura y Stack Tecnológico

* **Backend:** PHP 8.4 con `declare(strict_types=1)` y consultas preparadas mediante **PDO**.
* **Base de Datos:** MariaDB normalizada en **3FN** (`ordenes_trabajo`, `etapas_produccion`, `clientes`, `usuarios`, `auditoria_logs`, `rutas_plantillas_pasos`, etc.).
* **Frontend:** HTML5, Tailwind CSS, Font Awesome y JavaScript vanilla (`public/index.html`).
* **Seguridad e Integridad:**
  * Autenticación basada en sesiones PHP y contraseñas hasheadas con **Bcrypt**.
  * Control de acceso basado en roles (**RBAC**: `ADMIN`, `VENDEDOR`, `DISENO`, `OPERARIO_SUB`, `OPERARIO_BOR`).
  * Protección **CSRF** mediante token en peticiones de escritura.
  * Validación estricta de entradas de texto en backend (`validateStrictText()`) y prevención de órdenes duplicadas.
  * Registro en bitácora de auditoría y generación de hash **SHA-256** al aprobar diseños.

## Estructura del Proyecto

```text
├── api/                  # Endpoints REST (autenticación, órdenes, insumos, etc.)
├── config/               # Configuración de conexión a base de datos (PDO)
├── includes/             # Funciones de seguridad, sesión, RBAC y auditoría
├── public/               # Interfaz web (tablero Kanban, modales, bitácora)
└── sql/                  # Scripts de estructura y datos iniciales (3FN)
