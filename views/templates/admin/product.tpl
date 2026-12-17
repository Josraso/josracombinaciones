{*
* Pantalla de asignación rápida de un producto
* @author josra
*}
{capture name=jc_save_buttons}
  <button type="button" class="btn btn-primary pull-right jc-btn-save" disabled><i class="icon-save"></i> {l s='Guardar cambios' mod='josracombinaciones'} <span class="badge jc-dirty-count">0</span></button>
  <button type="button" class="btn btn-default pull-right jc-btn-discard" disabled><i class="icon-undo"></i> {l s='Descartar' mod='josracombinaciones'}</button>
  {if $jc_nav.next_url}
    <button type="button" class="btn btn-success pull-right jc-btn-save-next" data-next="{$jc_nav.next_url|escape:'html':'UTF-8'}"><i class="icon-save"></i> {l s='Guardar y siguiente' mod='josracombinaciones'}</button>
  {/if}
{/capture}
<div id="jc-app" class="jc-compact">
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-random"></i>
      #{$jc_product.id|intval} &middot; {$jc_product.name|escape:'html':'UTF-8'}
      {if $jc_product.reference} <small class="text-muted">({$jc_product.reference|escape:'html':'UTF-8'})</small>{/if}
      {if !$jc_product.active} <span class="label label-warning">{l s='Desactivado' mod='josracombinaciones'}</span>{/if}
      <span class="panel-heading-action">
        {if $jc_nav.total}<small class="text-muted">{$jc_nav.pos|intval} / {$jc_nav.total|intval}</small>{/if}
      </span>
    </div>
    <div class="btn-toolbar">
      <a href="{$jc_list_url|escape:'html':'UTF-8'}" class="btn btn-default" data-jc-nav="1"><i class="icon-arrow-left"></i> {l s='Listado' mod='josracombinaciones'}</a>
      <div class="btn-group">
        <a href="{if $jc_nav.prev_url}{$jc_nav.prev_url|escape:'html':'UTF-8'}{else}#{/if}" class="btn btn-default{if !$jc_nav.prev_url} disabled{/if}" data-jc-nav="1"><i class="icon-chevron-left"></i> {l s='Anterior' mod='josracombinaciones'}</a>
        <a href="{if $jc_nav.next_url}{$jc_nav.next_url|escape:'html':'UTF-8'}{else}#{/if}" class="btn btn-default{if !$jc_nav.next_url} disabled{/if}" data-jc-nav="1">{l s='Siguiente' mod='josracombinaciones'} <i class="icon-chevron-right"></i></a>
      </div>
      {if $jc_product.edit_url}
        <a href="{$jc_product.edit_url|escape:'html':'UTF-8'}" class="btn btn-default" target="_blank" rel="noopener"><i class="icon-external-link"></i> {l s='Abrir ficha del producto' mod='josracombinaciones'}</a>
      {/if}
      {$smarty.capture.jc_save_buttons nofilter}
    </div>
    <div id="jc-messages"></div>
  </div>

  {* Fotos del producto: subir, portada y orden. Se pueden soltar fotos en todo el bloque. *}
  <div class="panel" id="jc-drop">
    <div class="panel-heading">
      <i class="icon-picture"></i> {l s='Fotos del producto' mod='josracombinaciones'} <span class="badge" id="jc-img-count">0</span>
      <small class="text-muted">&nbsp;{l s='Arrastra para ordenar · la estrella marca la portada · suelta aquí fotos para subirlas' mod='josracombinaciones'}</small>
      <span class="panel-heading-action">
        <span id="jc-upload-status"></span>
        <input type="file" id="jc-file" accept="image/*" multiple style="display:none">
        <button type="button" class="btn btn-default btn-sm" id="jc-upload-btn"><i class="icon-upload"></i> {l s='Subir fotos' mod='josracombinaciones'}</button>
      </span>
    </div>
    <div id="jc-gallery" class="jc-gallery"></div>
  </div>

  {* Acciones masivas *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-bolt"></i> {l s='Asignación rápida a las seleccionadas' mod='josracombinaciones'}</div>
    <div class="row">
      <div class="col-lg-6">
        <div class="jc-bulk-label" title="{l s='Marca una o varias fotos y elige qué hacer con las combinaciones seleccionadas.' mod='josracombinaciones'}"><strong>{l s='Fotos' mod='josracombinaciones'}</strong> <i class="icon-question-sign text-muted"></i></div>
        <div id="jc-bulk-images" class="jc-bulk-images"></div>
        <div class="btn-group jc-mt">
          <button type="button" class="btn btn-default btn-sm" data-jc-img="add"><i class="icon-plus"></i> {l s='Añadir' mod='josracombinaciones'}</button>
          <button type="button" class="btn btn-default btn-sm" data-jc-img="replace"><i class="icon-refresh"></i> {l s='Sustituir' mod='josracombinaciones'}</button>
          <button type="button" class="btn btn-default btn-sm" data-jc-img="remove"><i class="icon-minus"></i> {l s='Quitar' mod='josracombinaciones'}</button>
          <button type="button" class="btn btn-default btn-sm" data-jc-img="clear"><i class="icon-eraser"></i> {l s='Dejar sin fotos' mod='josracombinaciones'}</button>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="jc-bulk-label"><strong>{l s='Datos' mod='josracombinaciones'}</strong></div>
        <div class="jc-bulk-data">
          <select class="form-control input-sm" id="jc-bulk-field" title="{l s='Campo' mod='josracombinaciones'}"></select>
          <select class="form-control input-sm" id="jc-bulk-mode" title="{l s='Operación' mod='josracombinaciones'}"></select>
          <input type="text" class="form-control input-sm" id="jc-bulk-value" placeholder="{l s='Valor' mod='josracombinaciones'}">
          <button type="button" class="btn btn-primary btn-sm" id="jc-bulk-apply"><i class="icon-bolt"></i> {l s='Aplicar' mod='josracombinaciones'}</button>
        </div>
        <p class="help-block" id="jc-bulk-help"></p>
      </div>
    </div>
  </div>

  {* Selección de combinaciones (justo encima de la tabla) *}
  <div class="panel">
    <div class="panel-heading" title="{l s='Elige un valor (por ejemplo Color = Rojo) y se marcan todas las combinaciones que lo llevan. Todo lo que apliques en la asignación rápida afecta solo a las marcadas.' mod='josracombinaciones'}">
      <i class="icon-check-square-o"></i> {l s='Seleccionar combinaciones' mod='josracombinaciones'}
      <span class="badge" id="jc-sel-count">0</span>
      <small class="text-muted">&nbsp;{l s='lo que apliques arriba afecta solo a las marcadas' mod='josracombinaciones'}</small>
    </div>
    <div class="jc-select-bar">
      <div class="form-inline" id="jc-attr-filters"></div>
      <div class="btn-group">
        <button type="button" class="btn btn-default btn-sm" data-jc-select="all"><i class="icon-check"></i> {l s='Todas' mod='josracombinaciones'}</button>
        <button type="button" class="btn btn-default btn-sm" data-jc-select="none"><i class="icon-check-empty"></i> {l s='Ninguna' mod='josracombinaciones'}</button>
        <button type="button" class="btn btn-default btn-sm" data-jc-select="invert"><i class="icon-exchange"></i> {l s='Invertir' mod='josracombinaciones'}</button>
        <button type="button" class="btn btn-default btn-sm" data-jc-select="nophoto"><i class="icon-picture"></i> {l s='Las que no tienen foto' mod='josracombinaciones'}</button>
      </div>
      <button type="button" class="btn btn-danger btn-sm" data-jc-select="delete"><i class="icon-trash"></i> {l s='Borrar seleccionadas' mod='josracombinaciones'}</button>
    </div>
  </div>

  {* Tabla de combinaciones *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-th"></i> {l s='Combinaciones' mod='josracombinaciones'} <span class="badge" id="jc-combo-count">0</span>
      <span class="panel-heading-action"><small class="text-muted" id="jc-base-info"></small></span>
    </div>
    <ul class="nav nav-tabs" id="jc-tabs">
      <li class="active"><a href="#" data-jc-tab="photos"><i class="icon-picture"></i> {l s='Fotos' mod='josracombinaciones'}</a></li>
      <li><a href="#" data-jc-tab="data"><i class="icon-list"></i> {l s='Precio, peso, stock y referencias' mod='josracombinaciones'}</a></li>
    </ul>
    <div class="jc-grid-wrap">
      <table class="table table-condensed jc-grid" id="jc-grid"></table>
    </div>
    <p class="help-block" id="jc-grid-help"></p>
    <div id="jc-messages-bottom"></div>
    <div class="panel-footer clearfix">
      {$smarty.capture.jc_save_buttons nofilter}
    </div>
  </div>
</div>

<script type="application/json" id="jc-data">{$jc_json nofilter}</script>
<script type="text/javascript">
  var jcTexts = {
    unsaved: "{l s='Tienes cambios sin guardar. Si sales ahora se perderán.' mod='josracombinaciones' js=1}",
    saving: "{l s='Guardando…' mod='josracombinaciones' js=1}",
    uploading: "{l s='Subiendo fotos…' mod='josracombinaciones' js=1}",
    noSelection: "{l s='No hay ninguna combinación seleccionada. Márcalas en la tabla o elige un valor de atributo.' mod='josracombinaciones' js=1}",
    noImagesSel: "{l s='Marca primero una o varias fotos.' mod='josracombinaciones' js=1}",
    applied: "{l s='Aplicado a %d combinaciones. Recuerda guardar.' mod='josracombinaciones' js=1}",
    badNumber: "{l s='El valor tiene que ser un número (usa punto o coma para los decimales).' mod='josracombinaciones' js=1}",
    badEan: "{l s='El EAN13 solo admite números, hasta 13 cifras.' mod='josracombinaciones' js=1}",
    serverError: "{l s='El servidor no ha respondido bien (%s). Revisa el registro de errores de PHP; los cambios no se han guardado.' mod='josracombinaciones' js=1}",
    any: "{l s='— cualquiera —' mod='josracombinaciones' js=1}",
    all: "{l s='Todos' mod='josracombinaciones' js=1}",
    none: "{l s='Ninguno' mod='josracombinaciones' js=1}",
    combination: "{l s='Combinación' mod='josracombinaciones' js=1}",
    defaultCol: "{l s='Por defecto' mod='josracombinaciones' js=1}",
    noImages: "{l s='Este producto aún no tiene fotos. Súbelas arriba y aparecerán aquí como columnas.' mod='josracombinaciones' js=1}",
    photosHelp: "{l s='Clic en una casilla para asignar o quitar la foto. Clic en la miniatura de la cabecera para ponerla o quitarla en todas las seleccionadas (o en todas si no hay ninguna seleccionada).' mod='josracombinaciones' js=1}",
    dataHelp: "{l s='Los impactos se suman al precio y al peso base del producto. Puedes escribir el impacto con o sin IVA: el otro se calcula solo (se guarda sin IVA, como PrestaShop). El stock se guarda como movimiento de stock del empleado.' mod='josracombinaciones' js=1}",
    priceImpact: "{l s='Impacto precio' mod='josracombinaciones' js=1}",
    finalPrice: "{l s='Precio final' mod='josracombinaciones' js=1}",
    weightImpact: "{l s='Impacto peso' mod='josracombinaciones' js=1}",
    finalWeight: "{l s='Peso final' mod='josracombinaciones' js=1}",
    stock: "{l s='Stock' mod='josracombinaciones' js=1}",
    reference: "{l s='Referencia' mod='josracombinaciones' js=1}",
    ean13: "{l s='EAN13' mod='josracombinaciones' js=1}",
    mpn: "{l s='MPN' mod='josracombinaciones' js=1}",
    minQty: "{l s='Cant. mínima' mod='josracombinaciones' js=1}",
    taxExcl: "{l s='sin IVA' mod='josracombinaciones' js=1}",
    taxIncl: "{l s='con IVA' mod='josracombinaciones' js=1}",
    base: "{l s='Base: %price% sin IVA (IVA %tax% %) · peso %weight% kg' mod='josracombinaciones' js=1}",
    cover: "{l s='Portada' mod='josracombinaciones' js=1}",
    makeCover: "{l s='Marcar como portada' mod='josracombinaciones' js=1}",
    fPrice: "{l s='Impacto en precio sin IVA' mod='josracombinaciones' js=1}",
    fPriceTi: "{l s='Impacto en precio con IVA' mod='josracombinaciones' js=1}",
    fFinal: "{l s='Precio final sin IVA' mod='josracombinaciones' js=1}",
    fFinalTi: "{l s='Precio final con IVA' mod='josracombinaciones' js=1}",
    fWeight: "{l s='Impacto en peso (kg)' mod='josracombinaciones' js=1}",
    fFinalWeight: "{l s='Peso final (kg)' mod='josracombinaciones' js=1}",
    fStock: "{l s='Stock' mod='josracombinaciones' js=1}",
    fRef: "{l s='Referencia' mod='josracombinaciones' js=1}",
    fEan: "{l s='EAN13' mod='josracombinaciones' js=1}",
    fMpn: "{l s='MPN' mod='josracombinaciones' js=1}",
    fMin: "{l s='Cantidad mínima' mod='josracombinaciones' js=1}",
    mSet: "{l s='Poner este valor' mod='josracombinaciones' js=1}",
    mAdd: "{l s='Sumar (usa negativo para restar)' mod='josracombinaciones' js=1}",
    mPct: "{l s='Sumar porcentaje sobre el impacto actual' mod='josracombinaciones' js=1}",
    mPattern: "{l s='Generar con patrón' mod='josracombinaciones' js=1}",
    mClear: "{l s='Vaciar' mod='josracombinaciones' js=1}",
    finalHelp: "{l s='Calcula el impacto para que el precio final quede en este valor.' mod='josracombinaciones' js=1}",
    stockHelp: "{l s='Cada cambio de stock se registra como movimiento de stock.' mod='josracombinaciones' js=1}",
    selectRow: "{l s='Seleccionar' mod='josracombinaciones' js=1}",
    deleteOne: "{l s='Borrar esta combinación' mod='josracombinaciones' js=1}",
    deleteConfirm: "{l s='¿Borrar %d combinaciones? Se borran con su stock, precios específicos y fotos asignadas, como desde la ficha del producto. No se puede deshacer. Los pedidos antiguos no cambian.' mod='josracombinaciones' js=1}",
    changeAttr: "{l s='Cambiar atributo' mod='josracombinaciones' js=1}",
    changeAttrShort: "{l s='Cambiar' mod='josracombinaciones' js=1}",
    changeAttrApply: "{l s='Cambiar valor' mod='josracombinaciones' js=1}",
    cancel: "{l s='Cancelar' mod='josracombinaciones' js=1}",
    changeAttrHelp: "{l s='Se cambia al momento y se conserva la misma combinación: stock, precio, referencia, EAN, fotos y pedidos siguen igual. Los pedidos antiguos mantienen el texto que tenían. Si ya existe otra combinación con esos valores, no se deja.' mod='josracombinaciones' js=1}",
    changeAttrConfirm: "{l s='¿Cambiar el valor de atributo de esta combinación? Se guarda al momento.' mod='josracombinaciones' js=1}"
  };
</script>
<script type="text/javascript" src="{$jc_js_url|escape:'html':'UTF-8'}"></script>
