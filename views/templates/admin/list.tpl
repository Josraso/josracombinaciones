{*
* Listado de productos con combinaciones
* @author josra
*}
<div class="panel" id="jc-filtros">
  <div class="panel-heading">
    <i class="icon-search"></i> {l s='Buscar productos con combinaciones' mod='josracombinaciones'}
    <span class="badge">{$jc_total|intval}</span>
    <span class="panel-heading-action"><small class="text-muted">v{$jc_version|escape:'html':'UTF-8'} beta</small></span>
  </div>
  <form method="get" action="{$jc_form_action|escape:'html':'UTF-8'}" class="form-horizontal">
    {foreach from=$jc_form_hidden key=k item=v}
      <input type="hidden" name="{$k|escape:'html':'UTF-8'}" value="{$v|escape:'html':'UTF-8'}">
    {/foreach}
    <input type="hidden" name="jc_filtrar" value="1">
    <div class="row">
      <div class="col-lg-4 col-md-6">
        <div class="form-group">
          <label class="control-label col-lg-3">{l s='Atributo' mod='josracombinaciones'}</label>
          <div class="col-lg-9">
            <select name="jc_grupo" class="form-control" onchange="this.form.submit()">
              <option value="0">{l s='Todos' mod='josracombinaciones'}</option>
              {foreach from=$jc_attr_groups item=g}
                <option value="{$g.id|intval}"{if $g.id == $jc_filters.grupo} selected{/if}>{$g.name|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
            <p class="help-block">{l s='Productos cuyas combinaciones usan este atributo (solo o junto con otros).' mod='josracombinaciones'}</p>
          </div>
        </div>
      </div>
    </div>
    <div class="row">
      <div class="col-lg-4 col-md-6">
        <div class="form-group">
          <label class="control-label col-lg-3">{l s='Buscar' mod='josracombinaciones'}</label>
          <div class="col-lg-9">
            <input type="text" name="jc_q" class="form-control" value="{$jc_filters.q|escape:'html':'UTF-8'}" placeholder="{l s='Nombre, referencia, EAN o ID (también de las combinaciones)' mod='josracombinaciones'}" autofocus>
          </div>
        </div>
      </div>
      <div class="col-lg-4 col-md-6">
        <div class="form-group">
          <label class="control-label col-lg-3">{l s='Categoría' mod='josracombinaciones'}</label>
          <div class="col-lg-9">
            <select name="jc_cat" class="form-control">
              <option value="0">{l s='Todas' mod='josracombinaciones'}</option>
              {foreach from=$jc_categories item=c}
                <option value="{$c.id|intval}"{if $c.id == $jc_filters.cat} selected{/if}>{$c.name|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
        </div>
      </div>
      <div class="col-lg-4 col-md-6">
        <div class="form-group">
          <label class="control-label col-lg-3">{l s='Marca' mod='josracombinaciones'}</label>
          <div class="col-lg-9">
            <select name="jc_manu" class="form-control">
              <option value="0">{l s='Todas' mod='josracombinaciones'}</option>
              {foreach from=$jc_manufacturers item=m}
                <option value="{$m.id_manufacturer|intval}"{if $m.id_manufacturer == $jc_filters.manu} selected{/if}>{$m.name|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
        </div>
      </div>
    </div>
    <div class="row">
      <div class="col-lg-4 col-md-6">
        <div class="form-group">
          <label class="control-label col-lg-3">{l s='Estado' mod='josracombinaciones'}</label>
          <div class="col-lg-9">
            <select name="jc_estado" class="form-control">
              <option value="">{l s='Todos' mod='josracombinaciones'}</option>
              <option value="sinfoto"{if $jc_filters.estado == 'sinfoto'} selected{/if}>{l s='Con combinaciones sin foto' mod='josracombinaciones'}</option>
              <option value="sinimagenes"{if $jc_filters.estado == 'sinimagenes'} selected{/if}>{l s='Producto sin ninguna foto' mod='josracombinaciones'}</option>
              <option value="sinstock"{if $jc_filters.estado == 'sinstock'} selected{/if}>{l s='Con combinaciones sin stock' mod='josracombinaciones'}</option>
              <option value="sinref"{if $jc_filters.estado == 'sinref'} selected{/if}>{l s='Con combinaciones sin referencia' mod='josracombinaciones'}</option>
              <option value="sinean"{if $jc_filters.estado == 'sinean'} selected{/if}>{l s='Con combinaciones sin EAN13' mod='josracombinaciones'}</option>
            </select>
          </div>
        </div>
      </div>
      <div class="col-lg-4 col-md-6">
        <div class="form-group">
          <label class="control-label col-lg-3">{l s='Activo' mod='josracombinaciones'}</label>
          <div class="col-lg-9">
            <select name="jc_active" class="form-control">
              <option value="">{l s='Todos' mod='josracombinaciones'}</option>
              <option value="1"{if $jc_filters.active === '1'} selected{/if}>{l s='Solo activos' mod='josracombinaciones'}</option>
              <option value="0"{if $jc_filters.active === '0'} selected{/if}>{l s='Solo desactivados' mod='josracombinaciones'}</option>
            </select>
          </div>
        </div>
      </div>
      <div class="col-lg-4 col-md-6">
        <div class="form-group">
          <label class="control-label col-lg-3">{l s='Orden' mod='josracombinaciones'}</label>
          <div class="col-lg-5">
            <select name="jc_orden" class="form-control">
              <option value="id_desc"{if $jc_filters.orden == 'id_desc'} selected{/if}>{l s='Más nuevos primero' mod='josracombinaciones'}</option>
              <option value="id_asc"{if $jc_filters.orden == 'id_asc'} selected{/if}>{l s='Más antiguos primero' mod='josracombinaciones'}</option>
              <option value="name_asc"{if $jc_filters.orden == 'name_asc'} selected{/if}>{l s='Nombre A-Z' mod='josracombinaciones'}</option>
              <option value="name_desc"{if $jc_filters.orden == 'name_desc'} selected{/if}>{l s='Nombre Z-A' mod='josracombinaciones'}</option>
              <option value="ref_asc"{if $jc_filters.orden == 'ref_asc'} selected{/if}>{l s='Referencia' mod='josracombinaciones'}</option>
              <option value="upd_desc"{if $jc_filters.orden == 'upd_desc'} selected{/if}>{l s='Modificados recientemente' mod='josracombinaciones'}</option>
            </select>
          </div>
          <div class="col-lg-4">
            <select name="jc_n" class="form-control" title="{l s='Por página' mod='josracombinaciones'}">
              {foreach from=[20,50,100,300] item=n}
                <option value="{$n|intval}"{if $n == $jc_filters.n} selected{/if}>{$n|intval} {l s='por página' mod='josracombinaciones'}</option>
              {/foreach}
            </select>
          </div>
        </div>
      </div>
    </div>
    <div class="panel-footer">
      <button type="submit" class="btn btn-primary pull-right"><i class="icon-search"></i> {l s='Buscar' mod='josracombinaciones'}</button>
      <a href="{$jc_clear_url|escape:'html':'UTF-8'}" class="btn btn-default"><i class="icon-eraser"></i> {l s='Quitar filtros' mod='josracombinaciones'}</a>
    </div>
  </form>
</div>

<div class="panel">
  <div class="panel-heading">
    <i class="icon-list"></i> {l s='Productos' mod='josracombinaciones'}
    <span class="badge">{$jc_total|intval}</span>
  </div>
  {if !$jc_rows}
    <div class="alert alert-info">{l s='No hay productos con combinaciones que cumplan estos filtros.' mod='josracombinaciones'}</div>
  {else}
    <div class="table-responsive">
      <table class="table jc-list">
        <thead>
          <tr>
            <th class="text-center">ID</th>
            <th></th>
            <th>{l s='Producto' mod='josracombinaciones'}</th>
            <th>{l s='Referencia' mod='josracombinaciones'}</th>
            <th>{l s='Marca' mod='josracombinaciones'}</th>
            <th>{l s='Atributos' mod='josracombinaciones'}</th>
            <th class="text-center">{l s='Combinaciones' mod='josracombinaciones'}</th>
            <th class="text-center">{l s='Fotos' mod='josracombinaciones'}</th>
            <th class="text-center">{l s='Sin foto' mod='josracombinaciones'}</th>
            <th class="text-center">{l s='Stock' mod='josracombinaciones'}</th>
            <th class="text-center">{l s='Activo' mod='josracombinaciones'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$jc_rows item=r}
            <tr class="jc-row-link" data-href="{$r.url|escape:'html':'UTF-8'}">
              <td class="text-center">{$r.id_product|intval}</td>
              <td class="jc-thumb-cell">{if $r.thumb}<img src="{$r.thumb|escape:'html':'UTF-8'}" alt="" class="img-thumbnail" loading="lazy">{else}<span class="text-muted"><i class="icon-picture"></i></span>{/if}</td>
              <td><a href="{$r.url|escape:'html':'UTF-8'}"><strong>{$r.name|escape:'html':'UTF-8'}</strong></a></td>
              <td>{$r.reference|escape:'html':'UTF-8'}</td>
              <td>{$r.manufacturer|escape:'html':'UTF-8'}</td>
              <td>{$r.groups|escape:'html':'UTF-8'}</td>
              <td class="text-center">{$r.n_comb|intval}</td>
              <td class="text-center">{if $r.n_img == 0}<span class="label label-danger">0</span>{else}{$r.n_img|intval}{/if}</td>
              <td class="text-center">{if $r.n_sinfoto > 0}<span class="label label-warning">{$r.n_sinfoto|intval}</span>{else}<span class="label label-success"><i class="icon-check"></i></span>{/if}</td>
              <td class="text-center">{if $r.stock <= 0}<span class="label label-danger">{$r.stock|intval}</span>{else}{$r.stock|intval}{/if}</td>
              <td class="text-center">{if $r.active}<i class="icon-check text-success"></i>{else}<i class="icon-remove text-danger"></i>{/if}</td>
              <td class="text-right"><a href="{$r.url|escape:'html':'UTF-8'}" class="btn btn-default btn-sm"><i class="icon-pencil"></i> {l s='Asignar' mod='josracombinaciones'}</a></td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
    {if $jc_pages > 1}
      <div class="row">
        <div class="col-lg-6 text-muted" style="padding-top:20px">
          {l s='Página' mod='josracombinaciones'} {$jc_filters.p|intval} / {$jc_pages|intval}
        </div>
        <div class="col-lg-6 text-right">
          <ul class="pagination">
            <li{if $jc_filters.p == 1} class="disabled"{/if}><a href="{$jc_first_url|escape:'html':'UTF-8'}">&laquo;</a></li>
            {foreach from=$jc_page_links item=pl}
              <li{if $pl.current} class="active"{/if}><a href="{$pl.url|escape:'html':'UTF-8'}">{$pl.n|intval}</a></li>
            {/foreach}
            <li{if $jc_filters.p == $jc_pages} class="disabled"{/if}><a href="{$jc_last_url|escape:'html':'UTF-8'}">&raquo;</a></li>
          </ul>
        </div>
      </div>
    {/if}
  {/if}
</div>
<script>
  (function () {
    var rows = document.querySelectorAll('.jc-row-link');
    for (var i = 0; i < rows.length; i++) {
      rows[i].addEventListener('click', function (e) {
        if (e.target.closest('a,button,input,select')) { return; }
        window.location.href = this.getAttribute('data-href');
      });
    }
  })();
</script>
