# Changelog

## 0.4.2 — 2026-12-17 (beta)
- "Seleccionar combinaciones": en cada atributo se pueden marcar varios valores a la vez (por ejemplo Talla S y M, Color Rojo y Azul). Dentro de un atributo vale cualquiera de los marcados; entre atributos, tienen que cumplirse todos. Con "Todos" y "Ninguno" en cada desplegable.

## 0.4.1 — 2026-12-17 (beta)
- Arreglado: los avisos mostraban `&quot;` en lugar de comillas (por ejemplo al cambiar un atributo).
- Borrar combinaciones desde la pantalla: una a una con la papelera de cada fila o todas las seleccionadas con "Borrar seleccionadas". Se borran con el mismo método que la ficha de producto de PrestaShop (stock, precios específicos, fotos asignadas, carritos y packs) y se elige otra combinación por defecto si hace falta. Queda apuntado en Registros.

## 0.4.0 — 2026-12-17 (beta)
- Nuevo botón "Cambiar" en cada combinación para cambiar el valor de uno o varios de sus atributos (por ejemplo Color: Amarillo flúor → Rojo) sin crear una combinación nueva: se conservan stock, precio, referencia, EAN, fotos y pedidos.
- No deja hacerlo si el producto ya tiene otra combinación con esos mismos valores, ni elegir un valor de otro grupo.
- Tras el cambio se refrescan las cachés del producto, el buscador y la navegación por capas (ps_facetedsearch), y queda apuntado en Parámetros avanzados > Registros con el producto, la combinación, el valor anterior, el nuevo y el empleado.
- Los pedidos ya hechos no cambian: conservan el nombre de la combinación que tenían.

## 0.3.1 — 2026-12-17 (beta)
- "Seleccionar combinaciones" pasa a estar justo encima de la tabla de combinaciones.
- Pantalla del producto más compacta: bloques más bajos, fotos más pequeñas, asignación de datos en una sola línea y ayudas al pasar el ratón, para que se vea casi todo sin bajar.
- Los botones Guardar cambios, Descartar y Guardar y siguiente salen también debajo de la tabla, y los avisos del guardado aparecen junto al botón pulsado.
- Se pueden soltar fotos para subirlas en todo el bloque de fotos.

## 0.3.0 — 2026-12-17 (beta)
- Impacto en precio con IVA y sin IVA, en dos columnas: escribes en cualquiera y la otra se calcula sola.
- El precio final indica cuál es sin IVA y cuál con IVA.
- Nueva opción en la asignación rápida: impacto en precio con IVA.
- Campos de la tabla algo más anchos.
- Conectado al servidor de actualizaciones: avisa de versiones nuevas y se actualiza desde la propia configuración (y en PS 8.1+ desde el gestor de módulos).

## 0.2.0 — 2026-12-17 (beta)
- Nuevo filtro "Atributo" arriba del listado: muestra los productos cuyas combinaciones usan ese atributo (por ejemplo Color), lo lleven solo o junto con otros.
- Nueva columna "Atributos" en el listado con los atributos que usa cada producto.
- Las combinaciones se leen como "Atributo - valor" (por ejemplo "Tamaño - 18"), también en los avisos al guardar.
- Casillas de la tabla de datos más estrechas y compactas.

## 0.1.1 — 2026-12-17 (beta)
- Arreglado: en PrestaShop 9 al guardar salía "El servidor no ha respondido bien… AdminNotFound" y no se guardaba nada. Ahora el guardado, la subida de fotos, la portada, el orden y los filtros usan la dirección correcta de la configuración del módulo en cada versión.

## 0.1.0 — 2026-12-17 (beta)
- Primera versión beta.
- Listado de productos con combinaciones: búsqueda por nombre, referencia, EAN o ID (también de las combinaciones), filtros por categoría, marca, activo y estado (combinaciones sin foto, sin stock, sin referencia, sin EAN), orden y paginación.
- Pantalla por producto con matriz foto × combinación: clic en la casilla para asignar o quitar, clic en la cabecera para ponerla en todas las seleccionadas.
- Selección de combinaciones por valor de atributo (por ejemplo Color = Rojo), todas, ninguna, invertir o las que no tienen foto.
- Asignación rápida a las seleccionadas: fotos (añadir, sustituir, quitar, dejar sin fotos) y datos (impacto en precio, precio final con o sin IVA, impacto en peso, peso final, stock, referencia, EAN13, MPN y cantidad mínima), con patrón para referencias y MPN.
- Edición en tabla de precio, peso, stock, referencias, EAN13, MPN, cantidad mínima y combinación por defecto.
- El stock se guarda como movimiento de stock del empleado.
- Subir fotos al producto, marcar portada y ordenar arrastrando, sin salir de la pantalla.
- Botones de producto anterior y siguiente, y "Guardar y siguiente".
