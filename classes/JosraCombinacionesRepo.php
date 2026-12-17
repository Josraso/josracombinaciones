<?php
/**
 * Lecturas: listado de productos con combinaciones y datos de un producto.
 *
 * @author    josra
 * @copyright josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosraCombinacionesRepo
{
    /** @var Context */
    protected $context;
    protected $idShop;
    protected $idLang;

    public function __construct(Context $context)
    {
        $this->context = $context;
        $this->idShop = (int) $context->shop->id;
        $this->idLang = (int) $context->language->id;
    }

    /* ------------------------------------------------------------------ */
    /*  Listado                                                           */
    /* ------------------------------------------------------------------ */

    protected function buildFrom(array $f)
    {
        $db = _DB_PREFIX_;
        $sql = ' FROM `' . $db . 'product` p
            INNER JOIN `' . $db . 'product_shop` ps ON (ps.id_product = p.id_product AND ps.id_shop = ' . $this->idShop . ')
            LEFT JOIN `' . $db . 'product_lang` pl ON (pl.id_product = p.id_product AND pl.id_lang = ' . $this->idLang . ' AND pl.id_shop = ' . $this->idShop . ')
            LEFT JOIN `' . $db . 'manufacturer` m ON (m.id_manufacturer = p.id_manufacturer)
            WHERE EXISTS (SELECT 1 FROM `' . $db . 'product_attribute` pa0 WHERE pa0.id_product = p.id_product)';

        if ($f['q'] !== '') {
            $like = '\'%' . pSQL($f['q']) . '%\'';
            $or = [
                'pl.name LIKE ' . $like,
                'p.reference LIKE ' . $like,
                'p.ean13 LIKE ' . $like,
                'EXISTS (SELECT 1 FROM `' . $db . 'product_attribute` paq WHERE paq.id_product = p.id_product AND (paq.reference LIKE ' . $like . ' OR paq.ean13 LIKE ' . $like . ' OR paq.mpn LIKE ' . $like . '))',
            ];
            if (ctype_digit($f['q'])) {
                $or[] = 'p.id_product = ' . (int) $f['q'];
            }
            $sql .= ' AND (' . implode(' OR ', $or) . ')';
        }

        if ((int) $f['cat'] > 0) {
            $cat = Db::getInstance()->getRow('SELECT nleft, nright FROM `' . $db . 'category` WHERE id_category = ' . (int) $f['cat']);
            if ($cat) {
                $sql .= ' AND EXISTS (SELECT 1 FROM `' . $db . 'category_product` cp
                    INNER JOIN `' . $db . 'category` c ON (c.id_category = cp.id_category)
                    WHERE cp.id_product = p.id_product AND c.nleft >= ' . (int) $cat['nleft'] . ' AND c.nright <= ' . (int) $cat['nright'] . ')';
            }
        }

        if ((int) $f['grupo'] > 0) {
            $sql .= ' AND EXISTS (SELECT 1 FROM `' . $db . 'product_attribute` pag
                INNER JOIN `' . $db . 'product_attribute_combination` pacg ON (pacg.id_product_attribute = pag.id_product_attribute)
                INNER JOIN `' . $db . 'attribute` ag ON (ag.id_attribute = pacg.id_attribute)
                WHERE pag.id_product = p.id_product AND ag.id_attribute_group = ' . (int) $f['grupo'] . ')';
        }

        if ((int) $f['manu'] > 0) {
            $sql .= ' AND p.id_manufacturer = ' . (int) $f['manu'];
        }

        if ($f['active'] === '1' || $f['active'] === '0') {
            $sql .= ' AND ps.active = ' . (int) $f['active'];
        }

        switch ($f['estado']) {
            case 'sinfoto':
                $sql .= ' AND EXISTS (SELECT 1 FROM `' . $db . 'product_attribute` pas WHERE pas.id_product = p.id_product
                    AND NOT EXISTS (SELECT 1 FROM `' . $db . 'product_attribute_image` pai WHERE pai.id_product_attribute = pas.id_product_attribute))';
                break;
            case 'sinimagenes':
                $sql .= ' AND NOT EXISTS (SELECT 1 FROM `' . $db . 'image` i WHERE i.id_product = p.id_product)';
                break;
            case 'sinstock':
                $sql .= ' AND EXISTS (SELECT 1 FROM `' . $db . 'stock_available` sa WHERE sa.id_product = p.id_product
                    AND sa.id_product_attribute > 0 AND sa.quantity <= 0' . StockAvailable::addSqlShopRestriction(null, null, 'sa') . ')';
                break;
            case 'sinref':
                $sql .= ' AND EXISTS (SELECT 1 FROM `' . $db . 'product_attribute` par WHERE par.id_product = p.id_product AND (par.reference IS NULL OR par.reference = \'\'))';
                break;
            case 'sinean':
                $sql .= ' AND EXISTS (SELECT 1 FROM `' . $db . 'product_attribute` pae WHERE pae.id_product = p.id_product AND (pae.ean13 IS NULL OR pae.ean13 = \'\'))';
                break;
        }

        return $sql;
    }

    protected function orderBy($orden)
    {
        $map = [
            'id_desc' => 'p.id_product DESC',
            'id_asc' => 'p.id_product ASC',
            'name_asc' => 'pl.name ASC, p.id_product ASC',
            'name_desc' => 'pl.name DESC, p.id_product DESC',
            'ref_asc' => 'p.reference ASC, p.id_product ASC',
            'upd_desc' => 'ps.date_upd DESC, p.id_product DESC',
        ];

        return isset($map[$orden]) ? $map[$orden] : $map['id_desc'];
    }

    public function countProducts(array $f)
    {
        return (int) Db::getInstance()->getValue('SELECT COUNT(*)' . $this->buildFrom($f));
    }

    public function getProducts(array $f)
    {
        $db = _DB_PREFIX_;
        $offset = (max(1, (int) $f['p']) - 1) * (int) $f['n'];
        $sql = 'SELECT p.id_product, pl.name, pl.link_rewrite, p.reference, ps.active, ps.price, m.name AS manufacturer,
            (SELECT COUNT(*) FROM `' . $db . 'product_attribute` pa WHERE pa.id_product = p.id_product) AS n_comb,
            (SELECT COUNT(*) FROM `' . $db . 'image` i WHERE i.id_product = p.id_product) AS n_img,
            (SELECT COUNT(*) FROM `' . $db . 'product_attribute` pa2 WHERE pa2.id_product = p.id_product
                AND NOT EXISTS (SELECT 1 FROM `' . $db . 'product_attribute_image` pai WHERE pai.id_product_attribute = pa2.id_product_attribute)) AS n_sinfoto,
            (SELECT SUM(sa.quantity) FROM `' . $db . 'stock_available` sa WHERE sa.id_product = p.id_product AND sa.id_product_attribute > 0'
                . StockAvailable::addSqlShopRestriction(null, null, 'sa') . ') AS stock,
            (SELECT ims.id_image FROM `' . $db . 'image_shop` ims WHERE ims.id_product = p.id_product AND ims.cover = 1 AND ims.id_shop = ' . $this->idShop . ' LIMIT 1) AS id_cover'
            . $this->buildFrom($f)
            . ' ORDER BY ' . $this->orderBy($f['orden'])
            . ' LIMIT ' . (int) $offset . ', ' . (int) $f['n'];

        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Anterior / siguiente según los filtros del listado.
     */
    public function getNavigation(array $f, $idProduct)
    {
        $ids = Db::getInstance()->executeS('SELECT p.id_product' . $this->buildFrom($f) . ' ORDER BY ' . $this->orderBy($f['orden']) . ' LIMIT 20000');
        $ids = is_array($ids) ? array_map('intval', array_column($ids, 'id_product')) : [];
        $pos = array_search((int) $idProduct, $ids, true);
        if ($pos === false) {
            return ['prev' => 0, 'next' => 0, 'pos' => 0, 'total' => count($ids)];
        }

        return [
            'prev' => $pos > 0 ? $ids[$pos - 1] : 0,
            'next' => isset($ids[$pos + 1]) ? $ids[$pos + 1] : 0,
            'pos' => $pos + 1,
            'total' => count($ids),
        ];
    }

    public function getAttributeGroupOptions()
    {
        $db = _DB_PREFIX_;
        $rows = Db::getInstance()->executeS('SELECT ag.id_attribute_group, agl.name, agl.public_name
            FROM `' . $db . 'attribute_group` ag
            INNER JOIN `' . $db . 'attribute_group_shop` ags ON (ags.id_attribute_group = ag.id_attribute_group AND ags.id_shop = ' . $this->idShop . ')
            LEFT JOIN `' . $db . 'attribute_group_lang` agl ON (agl.id_attribute_group = ag.id_attribute_group AND agl.id_lang = ' . $this->idLang . ')
            ORDER BY ag.position ASC');
        $out = [];
        foreach ((is_array($rows) ? $rows : []) as $r) {
            $name = $r['name'];
            if ($r['public_name'] && $r['public_name'] !== $r['name']) {
                $name .= ' (' . $r['public_name'] . ')';
            }
            $out[] = ['id' => (int) $r['id_attribute_group'], 'name' => $name];
        }

        return $out;
    }

    /**
     * Nombres de los grupos de atributos que usa cada producto (para la columna del listado).
     */
    public function getProductGroups(array $ids)
    {
        $ids = array_filter(array_map('intval', $ids));
        if (!$ids) {
            return [];
        }
        $db = _DB_PREFIX_;
        $rows = Db::getInstance()->executeS('SELECT DISTINCT pa.id_product, ag.id_attribute_group, ag.position, agl.public_name
            FROM `' . $db . 'product_attribute` pa
            INNER JOIN `' . $db . 'product_attribute_combination` pac ON (pac.id_product_attribute = pa.id_product_attribute)
            INNER JOIN `' . $db . 'attribute` a ON (a.id_attribute = pac.id_attribute)
            INNER JOIN `' . $db . 'attribute_group` ag ON (ag.id_attribute_group = a.id_attribute_group)
            LEFT JOIN `' . $db . 'attribute_group_lang` agl ON (agl.id_attribute_group = ag.id_attribute_group AND agl.id_lang = ' . $this->idLang . ')
            WHERE pa.id_product IN (' . implode(',', $ids) . ')
            ORDER BY ag.position ASC');
        $out = [];
        foreach ((is_array($rows) ? $rows : []) as $r) {
            $out[(int) $r['id_product']][] = $r['public_name'];
        }

        return $out;
    }

    public function getCategoryOptions()
    {
        $db = _DB_PREFIX_;
        $rows = Db::getInstance()->executeS('SELECT c.id_category, c.level_depth, cl.name
            FROM `' . $db . 'category` c
            INNER JOIN `' . $db . 'category_shop` cs ON (cs.id_category = c.id_category AND cs.id_shop = ' . $this->idShop . ')
            LEFT JOIN `' . $db . 'category_lang` cl ON (cl.id_category = c.id_category AND cl.id_lang = ' . $this->idLang . ' AND cl.id_shop = ' . $this->idShop . ')
            WHERE c.level_depth > 0
            ORDER BY c.nleft ASC');
        $out = [];
        foreach ((is_array($rows) ? $rows : []) as $r) {
            $out[] = [
                'id' => (int) $r['id_category'],
                'name' => str_repeat('— ', max(0, (int) $r['level_depth'] - 1)) . $r['name'],
            ];
        }

        return $out;
    }

    /**
     * Tipo de imagen de producto más pequeño con al menos $minWidth de ancho.
     */
    public function getThumbType($minWidth)
    {
        $types = ImageType::getImagesTypes('products', true);
        $best = null;
        foreach ($types as $t) {
            if ((int) $t['width'] >= $minWidth) {
                $best = $t['name'];
                break;
            }
        }
        if (!$best && $types) {
            $last = end($types);
            $best = $last['name'];
        }

        return $best;
    }

    /* ------------------------------------------------------------------ */
    /*  Datos de un producto                                              */
    /* ------------------------------------------------------------------ */

    public function getProductData($idProduct)
    {
        $db = _DB_PREFIX_;
        $idProduct = (int) $idProduct;
        $product = new Product($idProduct, false, $this->idLang, $this->idShop);
        if (!Validate::isLoadedObject($product)) {
            return null;
        }

        $combos = Db::getInstance()->executeS('SELECT pa.id_product_attribute, pa.reference, pa.ean13, pa.mpn,
                pas.price, pas.weight, pas.minimal_quantity, pas.default_on
            FROM `' . $db . 'product_attribute` pa
            INNER JOIN `' . $db . 'product_attribute_shop` pas ON (pas.id_product_attribute = pa.id_product_attribute AND pas.id_shop = ' . $this->idShop . ')
            WHERE pa.id_product = ' . $idProduct . '
            ORDER BY pa.id_product_attribute ASC');
        if (!$combos) {
            return null;
        }

        // Atributos de cada combinación, en el orden de los grupos.
        $attrRows = Db::getInstance()->executeS('SELECT pac.id_product_attribute, a.id_attribute, a.id_attribute_group, a.position AS a_pos,
                al.name AS a_name, ag.position AS g_pos, agl.public_name AS g_name
            FROM `' . $db . 'product_attribute_combination` pac
            INNER JOIN `' . $db . 'product_attribute` pa ON (pa.id_product_attribute = pac.id_product_attribute)
            INNER JOIN `' . $db . 'attribute` a ON (a.id_attribute = pac.id_attribute)
            INNER JOIN `' . $db . 'attribute_group` ag ON (ag.id_attribute_group = a.id_attribute_group)
            LEFT JOIN `' . $db . 'attribute_lang` al ON (al.id_attribute = a.id_attribute AND al.id_lang = ' . $this->idLang . ')
            LEFT JOIN `' . $db . 'attribute_group_lang` agl ON (agl.id_attribute_group = ag.id_attribute_group AND agl.id_lang = ' . $this->idLang . ')
            WHERE pa.id_product = ' . $idProduct . '
            ORDER BY ag.position ASC, a.position ASC');

        $groups = [];
        $comboAttrs = [];
        foreach ((is_array($attrRows) ? $attrRows : []) as $r) {
            $gid = (int) $r['id_attribute_group'];
            $aid = (int) $r['id_attribute'];
            if (!isset($groups[$gid])) {
                $groups[$gid] = ['id' => $gid, 'name' => $r['g_name'], 'pos' => (int) $r['g_pos'], 'values' => []];
            }
            $groups[$gid]['values'][$aid] = ['id' => $aid, 'name' => $r['a_name'], 'pos' => (int) $r['a_pos']];
            $comboAttrs[(int) $r['id_product_attribute']][] = ['group' => $gid, 'id' => $aid, 'name' => $r['a_name'], 'g_name' => $r['g_name'], 'a_pos' => (int) $r['a_pos']];
        }
        foreach ($groups as &$g) {
            $g['values'] = array_values($g['values']);
        }
        unset($g);

        // Imágenes del producto
        $thumbType = $this->getThumbType(90);
        $bigType = $this->getThumbType(400);
        $linkRewrite = $product->link_rewrite ?: 'p';
        $imgRows = Db::getInstance()->executeS('SELECT i.id_image, i.position, ims.cover
            FROM `' . $db . 'image` i
            INNER JOIN `' . $db . 'image_shop` ims ON (ims.id_image = i.id_image AND ims.id_shop = ' . $this->idShop . ')
            WHERE i.id_product = ' . $idProduct . '
            ORDER BY i.position ASC');
        $images = [];
        $stamp = time();
        foreach ((is_array($imgRows) ? $imgRows : []) as $r) {
            $id = (int) $r['id_image'];
            $images[] = [
                'id' => $id,
                'position' => (int) $r['position'],
                'cover' => (bool) $r['cover'],
                'thumb' => $this->context->link->getImageLink($linkRewrite, $id, $thumbType) . '?t=' . $stamp,
                'big' => $this->context->link->getImageLink($linkRewrite, $id, $bigType) . '?t=' . $stamp,
            ];
        }

        $assoc = Db::getInstance()->executeS('SELECT pai.id_product_attribute, pai.id_image
            FROM `' . $db . 'product_attribute_image` pai
            INNER JOIN `' . $db . 'product_attribute` pa ON (pa.id_product_attribute = pai.id_product_attribute)
            WHERE pa.id_product = ' . $idProduct);
        $comboImages = [];
        foreach ((is_array($assoc) ? $assoc : []) as $r) {
            if ((int) $r['id_image'] > 0) {
                $comboImages[(int) $r['id_product_attribute']][] = (int) $r['id_image'];
            }
        }

        $outCombos = [];
        foreach ($combos as $c) {
            $id = (int) $c['id_product_attribute'];
            $attrs = isset($comboAttrs[$id]) ? $comboAttrs[$id] : [];
            $labelParts = [];
            foreach ($attrs as $a) {
                $labelParts[] = $a['g_name'] . ' - ' . $a['name'];
            }
            $outCombos[] = [
                'id' => $id,
                'attrs' => $attrs,
                'label' => $labelParts ? implode(', ', $labelParts) : ('#' . $id),
                'default' => (bool) $c['default_on'],
                'images' => isset($comboImages[$id]) ? $comboImages[$id] : [],
                'price' => (float) $c['price'],
                'weight' => (float) $c['weight'],
                'quantity' => (int) StockAvailable::getQuantityAvailableByProduct($idProduct, $id, $this->idShop),
                'reference' => (string) $c['reference'],
                'ean13' => (string) $c['ean13'],
                'mpn' => (string) $c['mpn'],
                'minimal_quantity' => (int) $c['minimal_quantity'],
            ];
        }

        // Ordena las combinaciones por la posición de sus atributos (como en la ficha).
        usort($outCombos, function ($x, $y) {
            $n = max(count($x['attrs']), count($y['attrs']));
            for ($i = 0; $i < $n; ++$i) {
                $px = isset($x['attrs'][$i]) ? $x['attrs'][$i]['a_pos'] : -1;
                $py = isset($y['attrs'][$i]) ? $y['attrs'][$i]['a_pos'] : -1;
                if ($px !== $py) {
                    return $px < $py ? -1 : 1;
                }
            }

            return $x['id'] - $y['id'];
        });

        $editUrl = '';
        try {
            $editUrl = $this->context->link->getAdminLink('AdminProducts', true, ['id_product' => $idProduct, 'updateproduct' => 1], ['id_product' => $idProduct, 'updateproduct' => 1]);
        } catch (Exception $e) {
            $editUrl = '';
        }

        $taxRate = 0.0;
        try {
            $taxRate = (float) $product->getTaxesRate();
        } catch (Exception $e) {
            $taxRate = 0.0;
        }

        $groupsOut = array_values($groups);
        usort($groupsOut, function ($a, $b) {
            return $a['pos'] - $b['pos'];
        });

        // Todos los valores de cada grupo que usa el producto (para "Cambiar atributo")
        $groupValues = [];
        if ($groups) {
            $vals = Db::getInstance()->executeS('SELECT a.id_attribute, a.id_attribute_group, al.name
                FROM `' . $db . 'attribute` a
                INNER JOIN `' . $db . 'attribute_shop` ash ON (ash.id_attribute = a.id_attribute AND ash.id_shop = ' . $this->idShop . ')
                LEFT JOIN `' . $db . 'attribute_lang` al ON (al.id_attribute = a.id_attribute AND al.id_lang = ' . $this->idLang . ')
                WHERE a.id_attribute_group IN (' . implode(',', array_map('intval', array_keys($groups))) . ')
                ORDER BY a.position ASC, al.name ASC');
            foreach ((is_array($vals) ? $vals : []) as $v) {
                $groupValues[(int) $v['id_attribute_group']][] = ['id' => (int) $v['id_attribute'], 'name' => $v['name']];
            }
        }

        return [
            'group_values' => $groupValues,
            'product' => [
                'id' => $idProduct,
                'name' => is_array($product->name) ? reset($product->name) : $product->name,
                'reference' => (string) $product->reference,
                'price' => (float) $product->price,
                'weight' => (float) $product->weight,
                'tax_rate' => $taxRate,
                'active' => (bool) $product->active,
                'edit_url' => $editUrl,
            ],
            'images' => $images,
            'groups' => $groupsOut,
            'combos' => $outCombos,
        ];
    }
}
