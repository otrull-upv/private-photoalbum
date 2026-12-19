# Álbum privado (plugin de WordPress)

Álbum tipo scrapbook. Cada colaborador entra con un **enlace personal** (sin cuenta), monta su página (fotos con recorte y giro, marcos, filtros, comentarios, textos libres, fondo) y la envía a revisión. Tú apruebas. El álbum solo lo ven el **destinatario** (con su usuario de WordPress), los colaboradores y los administradores.

## Instalación

1. *Plugins → Añadir nuevo → Subir plugin* → `album-privado.zip` → Activar.
2. Al activarlo se crean dos páginas:
   - **Álbum – mi página** (`[album_privado_editor]`): donde trabajan los colaboradores.
   - **Álbum** (`[album_privado]`): el álbum.
   Puedes renombrarlas, moverlas o usar otras páginas con esos shortcodes (cámbialo en *Álbum privado → Ajustes*). Quítalas del menú del sitio si no quieres que aparezcan.
3. *Álbum privado → Ajustes*: título, **destinatario** (crea antes su usuario como «Suscriptor»), email de avisos y páginas máximas por colaborador.
4. *Álbum privado → Fondos*: sube el catálogo de fondos (apaisados, 3:2, ~1800 × 1200 px).
5. *Álbum privado → Colaboradores*: añade a cada persona y copia su enlace (o pulsa «Enviar enlace» si pusiste su email).

## Portada y visor

En *Ajustes → Portada del álbum* eliges el estilo:

- **Collage automático** (por defecto): hasta 7 fotos de las páginas publicadas, elegidas al azar cada vez, alrededor de una tarjeta con el título y la dedicatoria.
- **Imagen propia**: subes una imagen (mejor apaisada, ~2400 × 1600 px) y el título va encima.
- **Papel**: solo título y dedicatoria con un marco clásico.

La portada no muestra nombres. En el visor, junto a los botones, aparece «Página 3 de 12 · ✍️ Laura»; si desmarcas *Autor de cada página*, solo «Página 3 de 12» (y los nombres ni siquiera se envían al navegador).

## Secciones y portadas intermedias

En *Álbum privado → Organizar*:

- **Añadir sección** con su nombre. Ordénalas con ↑ ↓ o arrastrando por el asa ⠿.
- **Portada intermedia** de cada sección, a elegir:
  - *Título y texto*: sobre papel con marco.
  - *Imagen propia*: subes una imagen y el título y el texto van encima.
  - *Diseño en el editor*: pulsa «✏️ Diseñar la portada» y la montas con el mismo editor scrapbook que los colaboradores (fotos, textos, fondos). Se guarda sola.
- **Colocar páginas**: arrástralas entre secciones o dentro de una, o usa el desplegable y las flechas ← → (útil en tablet o móvil). Pulsa **Guardar organización**.
- Las páginas que apruebes llegan a «Sin sección», que se muestra al final del álbum sin portada. Las secciones vacías no aparecen.

En el visor, cada sección empieza con su portada; la barra inferior indica la sección y la página («La familia · Página 3 de 12 · ✍️ Laura») y un desplegable permite saltar a cualquier sección.

## Editar como administrador

*Álbum privado → Páginas* muestra todas las páginas de todos los colaboradores. Con **✏️ Editar** abres cualquiera en el mismo editor; lo que guardas se publica directamente (las fotos nuevas quedan a nombre del dueño de la página). También hay un enlace «✏️ Editar» en cada página de *Organizar*. Si entras en la página del editor de la web sin enlace siendo administrador, te remite aquí.

## Idiomas (español / English)

- **Panel de administración**: en español o inglés, por persona. Arriba a la derecha de cada pantalla del álbum hay un selector «🌐 Idioma del panel»: *Automático* (sigue el idioma del perfil de WordPress), *Español* o *English*. Solo afecta a quien lo cambia.
- **Correos a colaboradores** (enlace, página devuelta): en el idioma de cada colaborador (*Colaboradores → Editar → Idioma de sus correos*).
- **Aviso de página pendiente**: en el idioma del administrador que lo recibe.
- El editor de los colaboradores y el visor del álbum siguen en español.
- Traducción: `languages/album-privado-en_US.po` / `.mo`.

## Revisar ortografía

Con LanguageTool (faltas, tildes, concordancias, puntuación):

- **Una página**: botón «🔤 Revisar ortografía» en cada página pendiente y en cada página ya publicada (*Revisión*).
- **Todo el álbum**: botón «🔤 Revisar la ortografía de todo el álbum» arriba en *Revisión*. Revisa páginas publicadas y pendientes, portadas de sección (título, texto y diseño), título, dedicatoria y bienvenida. Va por tandas, con barra de progreso, y agrupa los avisos por página con un enlace para abrirla.
- Pulsar una sugerencia corrige y guarda al momento. En una página publicada se corrige la versión del álbum (y el borrador si tiene el mismo texto); en una pendiente, el borrador. «Ignorar» descarta el aviso.
- Solo se envían los textos, nunca las fotos, al servidor de *Ajustes → Corrector ortográfico* (por defecto el servicio público gratuito; si pide pausa, la revisión espera y continúa sola).

## Revisión en bloque

En *Revisión*, marca las páginas pendientes (o «Seleccionar todas») y pulsa «Aprobar las marcadas». Si un colaborador cambia una página mientras la revisas, esa no se aprueba y se avisa.

## Páginas: límites y separar

- **Límite por colaborador**: en *Colaboradores → Editar* pon el máximo de páginas de cada persona. Vacío = el límite general de *Ajustes*. La lista muestra «usadas / máximo».
- **＋ Página**: en el editor siempre está visible; si se llega al límite aparece desactivado con una explicación y el contador «x de y».
- **＋ Nueva página** (administrador): en *Páginas*, junto al nombre de cada colaborador, respetando su límite.
- **✂️ Separar página**: marca qué fotos y textos pasan a una página nueva. Se crea justo detrás (mismo fondo, misma sección y orden en el álbum), dentro del límite. Como colaborador ambas quedan como borrador; como administrador se publican directamente.

## Fondos

*Álbum privado → Fondos* muestra el catálogo y los fondos que ha subido cada colaborador (y los de las portadas de sección), con cuántas páginas usan cada uno. Solo se pueden eliminar los que no se usan, de uno en uno o todos los subidos sin usar de golpe (el catálogo no se toca con ese botón).

## Visor: pase automático y música

- **Controles**: flechas grandes a los lados de la página (aparecen al pasar el ratón; en el móvil, desliza), barra inferior con anterior/siguiente, barra de progreso, salto a secciones y pantalla completa. Teclado: ← → para pasar, espacio para el pase automático, M para la música.
- **Pase automático** (▶ Reproducir): pasa las páginas solo; la línea dorada de arriba marca el tiempo. Segundos por página en *Ajustes*.
- **Música**: en *Ajustes → Visor* subes una o varias canciones (MP3, M4A, AAC u OGG); suenan en orden y en bucle al abrir el álbum (los navegadores no dejan que suene antes de la primera pulsación). Cada persona puede silenciarla con el botón ♪ y el navegador lo recuerda. También va en el álbum sin conexión y en la copia de seguridad. Usa solo música que puedas compartir.

## Copiar y pegar en el editor

Selecciona una foto o un texto y pulsa **Copiar** (o Ctrl/⌘+C), cambia de página y pulsa **📋 Pegar** (o Ctrl/⌘+V). También: **Copiar toda la página**, **Duplicar** (Ctrl/⌘+D) y cortar (Ctrl/⌘+X). Lo copiado se conserva aunque recargues. Cada colaborador tiene su propio portapapeles; el administrador tiene uno común para todas las páginas y portadas que edita, y al pegar fotos de otra persona el plugin hace una copia propia para la página de destino.

## Exportar y copia de seguridad

*Álbum privado → Exportar*:

- **PDF**: el álbum publicado (portada, portadas de sección y páginas) en fotolibro 30 × 20 cm, A4 apaisado o tamaño pantalla, con calidad alta, media o de imprenta. Se genera en tu navegador.
- **JPG de cada página (.zip)**: una imagen por página, lo que piden los servicios de fotolibro.
- **Álbum sin conexión (.zip)**: el visor y todas las fotos; se abre `index.html` con doble clic, sin internet ni WordPress.
- **Copia de seguridad (.zip)**: todo (colaboradores con sus enlaces, borradores y páginas publicadas, secciones, fondos, fotos y ajustes).
- **Restaurar**: sustituye todo el álbum por el de una copia. Se sube por trozos de 2 MB, así que no le afecta el límite de subida del servidor. Los enlaces de los colaboradores siguen funcionando.

## Importar páginas ya maquetadas

En *Organizar → 📦 Importar páginas desde paquetes ZIP* puedes subir de una vez varios paquetes (.zip, una página cada uno, con `page.json` y sus imágenes). Las páginas entran publicadas, a nombre del autor indicado (se crea como colaborador si no existe, y puede retocarlas con su enlace) y en la sección indicada (se crea si no existe). Si vuelves a importar el mismo paquete, la página se sustituye en lugar de duplicarse. Cada paquete se sube por separado, así que solo cuenta el límite de subida por archivo del servidor (aparece en pantalla).

## Flujo

- El colaborador abre su enlace, monta la página (se guarda sola) y pulsa **Enviar a revisión**. Te llega un email.
- En *Álbum privado → Revisión* ves la nueva versión junto a la publicada. **Aprobar y publicar** o **Devolver** con un comentario (le llega por email si tiene email).
- Si cambia una página ya publicada, el álbum sigue mostrando la versión aprobada hasta que apruebes la nueva. Si la cambia mientras la estás revisando, la aprobación se bloquea y te avisa.
- **Desactivar** un enlace impide editar y ver el álbum, pero sus páginas publicadas se quedan. **Nuevo enlace** invalida el anterior. **Eliminar** borra sus páginas y fotos.
- El destinatario entra en la página **Álbum** con su usuario; si no ha iniciado sesión, se le pide.

## Privacidad de las fotos

Las fotos no van a la biblioteca de medios. Se guardan en `wp-content/uploads/album-privado-XXXX/` (nombre aleatorio), con nombres de archivo aleatorios, y se reprocesan al subir (se elimina el EXIF, incluida la ubicación GPS, y se limitan a 2400 px). Solo se sirven a través de WordPress comprobando quién las pide.

- **Apache / LiteSpeed** (la mayoría de hostings): la carpeta queda bloqueada con `.htaccess`.
- **Nginx**: `.htaccess` no se aplica. Los nombres aleatorios hacen que no se puedan adivinar, pero para bloquear la carpeta del todo añade a la configuración del servidor:

  ```nginx
  location ~* /wp-content/uploads/album-privado- { deny all; return 404; }
  ```

Las páginas del álbum se marcan como *no cachear* y *noindex*. Si usas un plugin de caché que no respete `DONOTCACHEPAGE`, excluye esas dos páginas manualmente.

## Requisitos

WordPress 6.0+, PHP 7.4+ con GD o Imagick (lo normal). Funciona en móvil (arrastrar, girar y escalar con los tiradores).

## Desinstalación

Por defecto, desinstalar el plugin **no** borra fotos ni datos. Para borrarlo todo, marca la casilla en *Ajustes* antes de desinstalar.

## Créditos

Fabric.js 5.3.0 y Cropper.js 1.6.2 (MIT), fuentes Caveat y Playfair Display (OFL), incluidas en el plugin: no se carga nada de servidores externos.
