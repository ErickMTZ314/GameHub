# GameHub

Plataforma web para subir, revisar y jugar videojuegos hechos en HTML5, Godot y Unity. Los jugadores se registran, suben sus juegos en un ZIP, marcan favoritos y guardan su progreso y puntuaciones. Los administradores revisan los juegos subidos y el creador del sistema tiene control total.

## Integrantes

Martínez González Erick Gabriel

## Tecnologías

PHP 8 (API REST en la carpeta api/), MariaDB con PDO y consultas parametrizadas, HTML5, CSS y Bootstrap 5, JavaScript con fetch (sin frameworks) y un SDK propio (js/gamehub-sdk.js) para que los juegos guarden progreso y puntuaciones. Se ejecuta sobre Apache con XAMPP o WAMP.

## Requisitos

Windows con XAMPP o WAMP (PHP 8 o superior y MariaDB 10.4 o superior) y un navegador moderno. Las extensiones pdo_mysql, zip y mbstring vienen activadas por defecto en ambos (En caso contrario activarlas).

## Pasos para instalar

Los pasos son los mismos para XAMPP y WAMP. Solo cambian las rutas, que se indican entre paréntesis.

1. Iniciar los servicios. En XAMPP, abrir el Panel de Control e iniciar Apache y MySQL. En WAMP, abrir WampServer y esperar a que el ícono de la barra de tareas esté en verde.

2. Copiar la carpeta GameHub a la carpeta pública del servidor (XAMPP: C:\xampp\htdocs\ ; WAMP: C:\wamp64\www\).

3. Abrir http://localhost/phpmyadmin (usuario root; sin contraseña por defecto) y crear el modelo de datos ejecutando los scripts de la carpeta sql/ en este orden, con la pestaña Importar:
   - sql/gamehub.sql
   - sql/auditoria.sql
   - sql/datos_ejemplo.sql (datos de demostración)

4. Crear los usuarios de la base de datos. Abrir sql/usuarios_bd.sql y cambiar TuClaveSegura (3 veces) por una contraseña propia (opcional). Después ejecutarlo como se explica en la sección siguiente.

5. Abrir config.php y escribir esa misma contraseña en DB_PASS y en la fila jugador de BD_POR_ROL. Si cambiaste las claves de gamehub_editor o gamehub_admin en el script, cámbialas también ahí.

6. Aumentar en php.ini los siguientes valores y reiniciar Apache.
  (XAMPP: C:\xampp\php\php.ini) ruta por defecto
  (WAMP: clic en el ícono de WampServer, menú PHP, php.ini)

  - upload_max_filesize = 1024M
  - post_max_size = 1100M
  - max_execution_time = 300
  - max_input_time = 300
  - memory_limit = 512M

## Forma de ejecutar los scripts

Se ejecutan desde phpMyAdmin: abrir http://localhost/phpmyadmin, ir a la pestaña Importar, elegir el archivo .sql y pulsar Continuar. Para sql/gamehub.sql no hace falta elegir una base de datos antes, porque el script la crea. Para sql/usuarios_bd.sql también se puede pegar su contenido en la pestaña SQL; es seguro ejecutarlo más de una vez y requiere que la base gamehub ya exista.

## Cómo arrancar

1. Verificar que Apache y MySQL estén iniciados.

2. Abrir la URL de acceso.

3. Iniciar sesión con una de las cuentas de ejemplo. Según el rol, el sistema se conecta automáticamente con el usuario de base de datos correspondiente: jugador con gamehub, admin con gamehub_editor y creador con gamehub_admin. Esto se controla con CONEXION_POR_ROL en config.php.

## Subir juegos

1. inicia sesion con los datos de ejemplo de ana.
   
2. dirigete al boton de agregar juego.
   
3. para subir un zip del juego solo da click en donde dice "haz click para elegirlo" o arrastra el zip.

4. dirigete a la ubicacion de la carpeta del proyecto y entre en la carpeta llamada "juegos_demo" ahi se encontrara con dos juegos.

## Datos de demostración

Las cuentas las crea sql/datos_ejemplo.sql. La contraseña de las tres es la misma.

Creador
    Nombre de usuario: creador
    Correo: creador@gamehub.test
    Contraseña: Demo12345

Administrador
    Nombre de usuario: admin
    Correo: admin@gamehub.test
    Contraseña: Demo12345

Jugador
    Nombre de usuario: ana
    Correo: ana@gamehub.test
    Contraseña: Demo12345

## URL de acceso

Aplicación: http://localhost/GameHub/

Documentación de la API: http://localhost/GameHub/docs.php

phpMyAdmin: http://localhost/phpmyadmin
