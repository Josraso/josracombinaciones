<?php
/**
 * Asignación rápida de combinaciones: fotos, precio, peso, stock, referencias y EAN.
 *
 * @author    josra
 * @copyright josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/JosracombinacionesUpdater.php';
require_once dirname(__FILE__) . '/classes/JosraCombinacionesRepo.php';
require_once dirname(__FILE__) . '/classes/JosraCombinacionesSaver.php';

class Josracombinaciones extends Module
{
    const PER_PAGE_DEFAULT = 50;

    public function __construct()
    {
        $this->name = 'josracombinaciones';
        $this->tab = 'administration';
        $this->version = '0.4.1';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '1.7.7.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = $this->l('Asignación rápida de combinaciones');
        $this->description = $this->l('Asigna fotos, peso, precio, stock, referencias y EAN a las combinaciones de forma rápida y masiva.');
    }

    public function install()
    {
        return parent::install() && $this->getUpdater()->registerHooks();
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();
        Configuration::deleteByName('JOSRACOMBINACIONES_UPD_TS');
        Configuration::deleteByName('JOSRACOMBINACIONES_UPD_INFO');
        Configuration::deleteByName('JOSRACOMBINACIONES_UPD_SU');
        Configuration::deleteByName('JOSRACOMBINACIONES_UPD_LT');

        return parent::uninstall();
    }

    public function getUpdater()
    {
        return new JosracombinacionesUpdater($this);
    }

    /** Aviso periódico al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /* ------------------------------------------------------------------ */
    /*  Configuración (todo el módulo vive aquí)                          */
    /* ------------------------------------------------------------------ */

    public function getContent()
    {
        if (Tools::getValue('jc_ajax')) {
            $this->ajaxDispatch();
        }

        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        $this->context->controller->addCSS($this->_path . 'views/css/admin.css?v=' . $this->version, 'all', null, false);

        $idProduct = (int) Tools::getValue('jc_id');
        if ($idProduct > 0) {
            return $output . $this->renderProduct($idProduct);
        }

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();
        $content = $this->renderList();

        return !empty($info['update_available'])
            ? $output . $panel . $content
            : $output . $content . $panel;
    }

    /**
     * URL completa de la configuración del módulo.
     * - PS 9: el controlador antiguo AdminModules ya no existe. index.php?controller=AdminModules solo funciona
     *   por redirección en GET; un POST (AJAX, formularios) da AdminNotFound. Hay que usar la ruta Symfony
     *   admin_module_configure_action (…/improve/modules/manage/action/configure/<módulo>?_token=…), que acepta GET y POST.
     * - PS 1.7/8: esa ruta Symfony solo redirige al controlador antiguo (perdería el POST), así que se usa
     *   la URL clásica completa index.php?controller=AdminModules&configure=…&token=…
     */
    public function getModuleUrl(array $extra = [])
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            try {
                $url = $this->context->link->getAdminLink(
                    'AdminModules',
                    true,
                    array_merge(['route' => 'admin_module_configure_action', 'module_name' => $this->name], $extra)
                );
                if ($url) {
                    return $url;
                }
            } catch (Exception $e) {
                // sigue con la URL clásica
            }
        }

        $scheme = Tools::usingSecureMode() ? 'https://' : 'http://';
        $params = array_merge([
            'controller' => 'AdminModules',
            'configure' => $this->name,
            'token' => Tools::getAdminTokenLite('AdminModules'),
        ], $extra);

        return $scheme . Tools::getHttpHost() . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_) . '/index.php?' . http_build_query($params);
    }

    /**
     * Para formularios GET: la URL sin query y sus parámetros como campos ocultos
     * (un formulario GET descarta la query de su action, incluido el token).
     */
    protected function getFormTarget()
    {
        $url = $this->getModuleUrl();
        $parts = explode('?', $url, 2);
        $hidden = [];
        if (isset($parts[1])) {
            parse_str(html_entity_decode($parts[1], ENT_QUOTES, 'UTF-8'), $hidden);
        }

        return ['action' => $parts[0], 'hidden' => $hidden];
    }

    /**
     * Filtros del listado: los del formulario o, si no llegan, los últimos usados.
     */
    protected function getFilters()
    {
        $defaults = [
            'q' => '',
            'grupo' => 0,
            'cat' => 0,
            'manu' => 0,
            'active' => '',
            'estado' => '',
            'orden' => 'id_desc',
            'n' => self::PER_PAGE_DEFAULT,
            'p' => 1,
        ];

        if (Tools::getIsset('jc_filtrar') || Tools::getIsset('jc_p')) {
            $filters = [
                'q' => trim((string) Tools::getValue('jc_q', '')),
                'grupo' => (int) Tools::getValue('jc_grupo', 0),
                'cat' => (int) Tools::getValue('jc_cat', 0),
                'manu' => (int) Tools::getValue('jc_manu', 0),
                'active' => (string) Tools::getValue('jc_active', ''),
                'estado' => (string) Tools::getValue('jc_estado', ''),
                'orden' => (string) Tools::getValue('jc_orden', 'id_desc'),
                'n' => (int) Tools::getValue('jc_n', self::PER_PAGE_DEFAULT),
                'p' => max(1, (int) Tools::getValue('jc_p', 1)),
            ];
            if (Tools::getIsset('jc_filtrar')) {
                $filters['p'] = 1;
            }
        } elseif (Tools::getIsset('jc_limpiar')) {
            $filters = $defaults;
        } else {
            $saved = [];
            if (!empty($this->context->cookie->jc_filtros)) {
                $decoded = json_decode($this->context->cookie->jc_filtros, true);
                if (is_array($decoded)) {
                    $saved = $decoded;
                }
            }
            $filters = array_merge($defaults, $saved);
        }

        if (!in_array($filters['n'], [20, 50, 100, 300], true)) {
            $filters['n'] = self::PER_PAGE_DEFAULT;
        }

        $this->context->cookie->jc_filtros = json_encode($filters);

        return array_merge($defaults, $filters);
    }

    protected function renderList()
    {
        $repo = new JosraCombinacionesRepo($this->context);
        $filters = $this->getFilters();
        $total = $repo->countProducts($filters);
        $pages = max(1, (int) ceil($total / $filters['n']));
        if ($filters['p'] > $pages) {
            $filters['p'] = $pages;
            $this->context->cookie->jc_filtros = json_encode($filters);
        }
        $rows = $repo->getProducts($filters);
        $formTarget = $this->getFormTarget();

        $thumbType = $repo->getThumbType(90);
        $productGroups = $repo->getProductGroups(array_column($rows, 'id_product'));
        foreach ($rows as &$row) {
            $row['groups'] = isset($productGroups[(int) $row['id_product']]) ? implode(', ', $productGroups[(int) $row['id_product']]) : '';
            $row['thumb'] = '';
            if ((int) $row['id_cover']) {
                $row['thumb'] = $this->context->link->getImageLink($row['link_rewrite'] ?: 'p', (int) $row['id_cover'], $thumbType);
            }
            $row['url'] = $this->getModuleUrl(['jc_id' => (int) $row['id_product']]);
        }
        unset($row);

        $pageLinks = [];
        $from = max(1, $filters['p'] - 3);
        $to = min($pages, $filters['p'] + 3);
        for ($i = $from; $i <= $to; ++$i) {
            $pageLinks[] = ['n' => $i, 'url' => $this->listUrl($filters, $i), 'current' => $i == $filters['p']];
        }

        $this->context->smarty->assign([
            'jc_rows' => $rows,
            'jc_total' => $total,
            'jc_filters' => $filters,
            'jc_pages' => $pages,
            'jc_page_links' => $pageLinks,
            'jc_first_url' => $this->listUrl($filters, 1),
            'jc_last_url' => $this->listUrl($filters, $pages),
            'jc_categories' => $repo->getCategoryOptions(),
            'jc_attr_groups' => $repo->getAttributeGroupOptions(),
            'jc_manufacturers' => Manufacturer::getManufacturers(false, (int) $this->context->language->id, false),
            'jc_form_hidden' => $formTarget['hidden'],
            'jc_form_action' => $formTarget['action'],
            'jc_clear_url' => $this->getModuleUrl(['jc_limpiar' => 1]),
            'jc_version' => $this->version,
        ]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . $this->name . '/views/templates/admin/list.tpl');
    }

    /** Texto traducido sin escapar, para pasarlo al JS (que escapa al pintar) */
    protected function lJs($s)
    {
        return html_entity_decode($this->l($s), ENT_QUOTES, 'UTF-8');
    }

    protected function listUrl(array $filters, $page)
    {
        return $this->getModuleUrl([
            'jc_q' => $filters['q'],
            'jc_grupo' => $filters['grupo'],
            'jc_cat' => $filters['cat'],
            'jc_manu' => $filters['manu'],
            'jc_active' => $filters['active'],
            'jc_estado' => $filters['estado'],
            'jc_orden' => $filters['orden'],
            'jc_n' => $filters['n'],
            'jc_p' => $page,
        ]);
    }

    protected function renderProduct($idProduct)
    {
        $repo = new JosraCombinacionesRepo($this->context);
        $data = $repo->getProductData($idProduct);
        if (!$data) {
            return $this->displayError(sprintf($this->l('El producto #%d no existe o no tiene combinaciones. Puede que se haya borrado o que sus combinaciones se hayan eliminado.'), $idProduct))
                . '<p><a class="btn btn-default" href="' . htmlspecialchars($this->getModuleUrl(), ENT_QUOTES, 'UTF-8') . '"><i class="icon-arrow-left"></i> ' . $this->l('Volver al listado') . '</a></p>';
        }

        $filters = $this->getFilters();
        $nav = $repo->getNavigation($filters, $idProduct);
        $data['nav'] = [
            'pos' => $nav['pos'],
            'total' => $nav['total'],
            'prev_url' => $nav['prev'] ? $this->getModuleUrl(['jc_id' => $nav['prev']]) : '',
            'next_url' => $nav['next'] ? $this->getModuleUrl(['jc_id' => $nav['next']]) : '',
        ];
        $data['ajax_url'] = $this->getModuleUrl(['jc_ajax' => 1, 'jc_id' => $idProduct]);
        $data['list_url'] = $this->getModuleUrl();
        $data['max_upload'] = (int) Tools::getMaxUploadSize();
        $data['stock_management'] = (bool) Configuration::get('PS_STOCK_MANAGEMENT');
        $data['currency_sign'] = $this->context->currency->sign;
        $data['pattern_help'] = $this->lJs('Patrón: {REF} referencia del producto, {VALORES} valores de la combinación separados por guiones, {ID} ID de la combinación, {N} número correlativo. Ejemplo: {REF}-{VALORES}');

        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $this->context->smarty->assign([
            'jc_json' => $json,
            'jc_product' => $data['product'],
            'jc_nav' => $data['nav'],
            'jc_list_url' => $data['list_url'],
            'jc_js_url' => $this->_path . 'views/js/admin.js?v=' . $this->version,
        ]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . $this->name . '/views/templates/admin/product.tpl');
    }

    /* ------------------------------------------------------------------ */
    /*  AJAX                                                              */
    /* ------------------------------------------------------------------ */

    protected function ajaxDispatch()
    {
        @ini_set('display_errors', 'off');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $idProduct = (int) Tools::getValue('jc_id');
        $action = (string) Tools::getValue('action');
        $saver = new JosraCombinacionesSaver($this, $this->context);
        $repo = new JosraCombinacionesRepo($this->context);

        try {
            if (!$idProduct || !Validate::isLoadedObject(new Product($idProduct))) {
                throw new Exception(sprintf($this->l('El producto #%d no existe. Puede que se haya borrado mientras lo editabas.'), $idProduct));
            }

            switch ($action) {
                case 'save':
                    $payload = json_decode((string) Tools::getValue('payload'), true);
                    if (!is_array($payload)) {
                        throw new Exception($this->l('No han llegado los cambios al servidor (datos vacíos o cortados). Si son muchas combinaciones, revisa max_input_vars y post_max_size de PHP.'));
                    }
                    $result = $saver->save($idProduct, $payload);
                    break;
                case 'upload':
                    $result = $saver->upload($idProduct, isset($_FILES['images']) ? $_FILES['images'] : null);
                    break;
                case 'changeattr':
                    $attrs = Tools::getValue('attrs');
                    $result = $saver->changeAttributes($idProduct, (int) Tools::getValue('id_pa'), is_array($attrs) ? $attrs : []);
                    break;
                case 'delete':
                    $ids = Tools::getValue('ids');
                    $result = $saver->deleteCombinations($idProduct, is_array($ids) ? $ids : []);
                    break;
                case 'cover':
                    $result = $saver->setCover($idProduct, (int) Tools::getValue('id_image'));
                    break;
                case 'order':
                    $ids = Tools::getValue('ids');
                    $result = $saver->setOrder($idProduct, is_array($ids) ? $ids : []);
                    break;
                case 'reload':
                    $result = ['ok' => true, 'messages' => [], 'errors' => []];
                    break;
                default:
                    throw new Exception(sprintf($this->l('Acción "%s" desconocida.'), $action));
            }

            $result['data'] = $repo->getProductData($idProduct);
        } catch (Exception $e) {
            $result = ['ok' => false, 'errors' => [$e->getMessage()], 'messages' => []];
        }

        // $this->l() devuelve el texto escapado para HTML; el JS ya escapa al pintar, así que aquí va en limpio
        foreach (['messages', 'errors'] as $k) {
            if (isset($result[$k]) && is_array($result[$k])) {
                foreach ($result[$k] as $i => $txt) {
                    $result[$k][$i] = html_entity_decode((string) $txt, ENT_QUOTES, 'UTF-8');
                }
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result);
        exit;
    }
}
