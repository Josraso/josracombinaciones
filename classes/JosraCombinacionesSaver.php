<?php
/**
 * Escrituras: combinaciones, stock (con movimiento), fotos, portada y orden.
 *
 * @author    josra
 * @copyright josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosraCombinacionesSaver
{
    /** @var Module */
    protected $module;
    /** @var Context */
    protected $context;

    public function __construct(Module $module, Context $context)
    {
        $this->module = $module;
        $this->context = $context;
    }

    /** Texto traducido en limpio (Module::l lo devuelve escapado para HTML y el JS ya escapa al pintar) */
    protected function l($s)
    {
        return html_entity_decode($this->module->l($s, 'josracombinacionessaver'), ENT_QUOTES, 'UTF-8');
    }

    protected function productImageIds($idProduct)
    {
        $rows = Db::getInstance()->executeS('SELECT id_image FROM `' . _DB_PREFIX_ . 'image` WHERE id_product = ' . (int) $idProduct);

        return is_array($rows) ? array_map('intval', array_column($rows, 'id_image')) : [];
    }

    protected function toFloat($v)
    {
        return (float) str_replace(',', '.', trim((string) $v));
    }

    /**
     * Guarda los cambios de un producto.
     *
     * $payload = [
     *   'combos' => [id_product_attribute => ['price' => .., 'weight' => .., 'quantity' => .., 'reference' => ..,
     *                 'ean13' => .., 'mpn' => .., 'minimal_quantity' => .., 'images' => [id_image, ...]]],
     *   'default' => id_product_attribute (opcional),
     * ]
     */
    public function save($idProduct, array $payload)
    {
        $idProduct = (int) $idProduct;
        $errors = [];
        $messages = [];
        $validImages = $this->productImageIds($idProduct);
        $count = ['combos' => 0, 'images' => 0, 'stock' => 0];

        $combos = isset($payload['combos']) && is_array($payload['combos']) ? $payload['combos'] : [];

        foreach ($combos as $idPa => $fields) {
            $idPa = (int) $idPa;
            if (!is_array($fields)) {
                continue;
            }
            $combination = new Combination($idPa, null, (int) $this->context->shop->id);
            if (!Validate::isLoadedObject($combination) || (int) $combination->id_product !== $idProduct) {
                $errors[] = sprintf($this->l('La combinación #%d no se ha guardado: ya no existe o no pertenece a este producto (puede que se haya borrado desde la ficha).'), $idPa);
                continue;
            }
            $label = $this->comboLabel($idPa);

            // Campos de la combinación
            $changed = false;
            foreach (['price', 'weight'] as $f) {
                if (array_key_exists($f, $fields)) {
                    $combination->{$f} = $this->toFloat($fields[$f]);
                    $changed = true;
                }
            }
            foreach (['reference', 'ean13', 'mpn'] as $f) {
                if (array_key_exists($f, $fields)) {
                    $combination->{$f} = trim((string) $fields[$f]);
                    $changed = true;
                }
            }
            if (array_key_exists('minimal_quantity', $fields)) {
                $combination->minimal_quantity = max(1, (int) $fields['minimal_quantity']);
                $changed = true;
            }

            if ($changed) {
                $valid = $combination->validateFields(false, true);
                if ($valid !== true) {
                    $errors[] = sprintf($this->l('%s: no se ha guardado porque un dato no es válido (%s).'), $label, strip_tags($valid));
                    continue;
                }
                try {
                    if (!$combination->update()) {
                        $errors[] = sprintf($this->l('%s: PrestaShop no ha podido guardar la combinación en la base de datos.'), $label);
                        continue;
                    }
                    ++$count['combos'];
                } catch (Exception $e) {
                    $errors[] = sprintf($this->l('%s: error al guardar (%s).'), $label, $e->getMessage());
                    continue;
                }
            }

            // Fotos
            if (array_key_exists('images', $fields)) {
                $ids = is_array($fields['images']) ? array_map('intval', $fields['images']) : [];
                $ids = array_values(array_unique(array_intersect($ids, $validImages)));
                if ($combination->setImages($ids)) {
                    ++$count['images'];
                } else {
                    $errors[] = sprintf($this->l('%s: no se han podido guardar las fotos asignadas.'), $label);
                }
            }

            // Stock: StockAvailable::setQuantity registra el movimiento de stock (empleado) y lanza actionUpdateQuantity.
            if (array_key_exists('quantity', $fields)) {
                $newQty = (int) $fields['quantity'];
                $oldQty = (int) StockAvailable::getQuantityAvailableByProduct($idProduct, $idPa, (int) $this->context->shop->id);
                if ($newQty !== $oldQty) {
                    try {
                        StockAvailable::setQuantity($idProduct, $idPa, $newQty, null, true);
                        ++$count['stock'];
                    } catch (Exception $e) {
                        $errors[] = sprintf($this->l('%s: no se ha podido cambiar el stock (%s).'), $label, $e->getMessage());
                    }
                }
            }
        }

        // Combinación por defecto
        if (!empty($payload['default'])) {
            $idDefault = (int) $payload['default'];
            $exists = (int) Db::getInstance()->getValue('SELECT id_product_attribute FROM `' . _DB_PREFIX_ . 'product_attribute`
                WHERE id_product = ' . $idProduct . ' AND id_product_attribute = ' . $idDefault);
            if ($exists) {
                $product = new Product($idProduct);
                $product->deleteDefaultAttributes();
                $product->setDefaultAttribute($idDefault);
                $messages[] = sprintf($this->l('Combinación por defecto: %s.'), $this->comboLabel($idDefault));
            } else {
                $errors[] = $this->l('No se ha cambiado la combinación por defecto: la elegida ya no existe en este producto.');
            }
        }

        if ($count['combos'] || $count['images'] || $count['stock'] || !empty($payload['default'])) {
            $this->afterProductChange($idProduct);
        }

        if ($count['combos']) {
            $messages[] = sprintf($this->l('%d combinaciones con datos actualizados.'), $count['combos']);
        }
        if ($count['images']) {
            $messages[] = sprintf($this->l('%d combinaciones con fotos actualizadas.'), $count['images']);
        }
        if ($count['stock']) {
            $messages[] = sprintf($this->l('%d cambios de stock registrados como movimiento de stock.'), $count['stock']);
        }
        if (!$messages && !$errors) {
            $messages[] = $this->l('No había nada que guardar.');
        }

        return ['ok' => empty($errors), 'errors' => $errors, 'messages' => $messages];
    }

    /**
     * Avisa al resto de módulos (buscador, feeds, sincronizaciones) de que el producto ha cambiado.
     */
    protected function afterProductChange($idProduct)
    {
        try {
            $product = new Product((int) $idProduct);
            if (Validate::isLoadedObject($product)) {
                Hook::exec('actionProductUpdate', ['id_product' => (int) $idProduct, 'product' => $product]);
            }
        } catch (Exception $e) {
            // Un módulo de terceros que falla en el hook no debe deshacer lo ya guardado.
        }
    }

    protected function comboLabel($idPa)
    {
        $rows = Db::getInstance()->executeS('SELECT CONCAT(agl.public_name, \' - \', al.name) AS name FROM `' . _DB_PREFIX_ . 'product_attribute_combination` pac
            INNER JOIN `' . _DB_PREFIX_ . 'attribute` a ON (a.id_attribute = pac.id_attribute)
            INNER JOIN `' . _DB_PREFIX_ . 'attribute_group` ag ON (ag.id_attribute_group = a.id_attribute_group)
            LEFT JOIN `' . _DB_PREFIX_ . 'attribute_lang` al ON (al.id_attribute = a.id_attribute AND al.id_lang = ' . (int) $this->context->language->id . ')
            LEFT JOIN `' . _DB_PREFIX_ . 'attribute_group_lang` agl ON (agl.id_attribute_group = ag.id_attribute_group AND agl.id_lang = ' . (int) $this->context->language->id . ')
            WHERE pac.id_product_attribute = ' . (int) $idPa . '
            ORDER BY ag.position ASC');
        $names = is_array($rows) ? array_column($rows, 'name') : [];

        return $names ? implode(', ', $names) : ('#' . (int) $idPa);
    }

    /* ------------------------------------------------------------------ */
    /*  Cambiar el valor de atributo de una combinación existente          */
    /* ------------------------------------------------------------------ */

    /**
     * Cambia uno o varios valores de atributo de una combinación conservando su id_product_attribute
     * (stock, precios, referencias, EAN, fotos y pedidos siguen enlazados).
     *
     * Los pedidos antiguos no cambian: OrderDetail guarda en product_name el nombre del producto con
     * el texto de la combinación en el momento de la compra (classes/order/OrderDetail.php, create()).
     *
     * @param array $changes [id_attribute_group => id_attribute nuevo]
     */
    public function changeAttributes($idProduct, $idPa, array $changes)
    {
        $idProduct = (int) $idProduct;
        $idPa = (int) $idPa;
        $db = Db::getInstance();
        $p = _DB_PREFIX_;

        $owner = (int) $db->getValue('SELECT id_product FROM `' . $p . 'product_attribute` WHERE id_product_attribute = ' . $idPa);
        if ($owner !== $idProduct) {
            return $this->fail(sprintf($this->l('La combinación #%d ya no existe o no pertenece a este producto. Recarga la página.'), $idPa));
        }

        // Atributos actuales de la combinación, por grupo
        $rows = $db->executeS('SELECT pac.id_attribute, a.id_attribute_group
            FROM `' . $p . 'product_attribute_combination` pac
            INNER JOIN `' . $p . 'attribute` a ON (a.id_attribute = pac.id_attribute)
            WHERE pac.id_product_attribute = ' . $idPa);
        $current = [];
        foreach ((is_array($rows) ? $rows : []) as $r) {
            $current[(int) $r['id_attribute_group']] = (int) $r['id_attribute'];
        }

        $replace = [];
        foreach ($changes as $gid => $newAid) {
            $gid = (int) $gid;
            $newAid = (int) $newAid;
            if (!isset($current[$gid])) {
                return $this->fail($this->l('La combinación no tiene ese grupo de atributos; solo se puede cambiar el valor de un grupo que ya lleve.'));
            }
            if ($newAid === $current[$gid]) {
                continue;
            }
            $newGroup = (int) $db->getValue('SELECT id_attribute_group FROM `' . $p . 'attribute` WHERE id_attribute = ' . $newAid);
            if ($newGroup !== $gid) {
                return $this->fail(sprintf($this->l('El valor elegido (#%d) no pertenece al mismo grupo de atributos que el que sustituye. No se ha cambiado nada.'), $newAid));
            }
            $replace[$current[$gid]] = $newAid;
        }

        if (!$replace) {
            return ['ok' => true, 'errors' => [], 'messages' => [$this->l('No has cambiado ningún valor: la combinación se queda igual.')]];
        }

        // Conjunto resultante y comprobación de duplicados en el mismo producto
        $result = [];
        foreach ($current as $gid => $aid) {
            $result[] = isset($replace[$aid]) ? $replace[$aid] : $aid;
        }
        sort($result);
        $resultKey = implode(',', $result);

        $others = $db->executeS('SELECT pac.id_product_attribute, GROUP_CONCAT(pac.id_attribute ORDER BY pac.id_attribute ASC SEPARATOR \',\') AS ids
            FROM `' . $p . 'product_attribute_combination` pac
            INNER JOIN `' . $p . 'product_attribute` pa ON (pa.id_product_attribute = pac.id_product_attribute)
            WHERE pa.id_product = ' . $idProduct . ' AND pac.id_product_attribute <> ' . $idPa . '
            GROUP BY pac.id_product_attribute');
        foreach ((is_array($others) ? $others : []) as $o) {
            if ((string) $o['ids'] === $resultKey) {
                return $this->fail(sprintf(
                    $this->l('No se puede: el producto ya tiene otra combinación con esos mismos atributos (%s, #%d). Cambia otro valor o borra antes la otra combinación.'),
                    $this->comboLabel((int) $o['id_product_attribute']),
                    (int) $o['id_product_attribute']
                ));
            }
        }

        $before = $this->comboLabel($idPa);

        // Guardado en una transacción: o se cambian todos los valores o ninguno
        $db->execute('START TRANSACTION');
        try {
            foreach ($replace as $oldAid => $newAid) {
                $ok = $db->update(
                    'product_attribute_combination',
                    ['id_attribute' => (int) $newAid],
                    'id_product_attribute = ' . $idPa . ' AND id_attribute = ' . (int) $oldAid
                );
                if (!$ok || (int) $db->Affected_Rows() !== 1) {
                    throw new Exception(sprintf($this->l('la base de datos no ha aceptado el cambio del valor #%d (%s)'), (int) $oldAid, $db->getMsgError()));
                }
            }
            $db->execute('COMMIT');
        } catch (Exception $e) {
            $db->execute('ROLLBACK');

            return $this->fail(sprintf($this->l('No se ha cambiado nada: %s.'), $e->getMessage()));
        }

        $after = $this->comboLabel($idPa);

        // Registro en el log de PrestaShop
        $employee = $this->context->employee;
        $who = $employee ? trim($employee->firstname . ' ' . $employee->lastname) . ' (#' . (int) $employee->id . ')' : '?';
        PrestaShopLogger::addLog(
            sprintf('josracombinaciones: producto #%d, combinación #%d: "%s" -> "%s" por %s', $idProduct, $idPa, $before, $after, $who),
            1,
            null,
            'Combination',
            $idPa,
            true,
            $employee ? (int) $employee->id : null
        );

        $this->afterAttributeChange($idProduct, $idPa, $result);

        return ['ok' => true, 'errors' => [], 'messages' => [sprintf($this->l('Combinación #%d cambiada: "%s" ahora es "%s". Stock, precios, referencias, fotos y pedidos se conservan.'), $idPa, $before, $after)]];
    }

    /**
     * Borra combinaciones con el mismo método que PrestaShop:
     * - PS 8.1+: comando nativo BulkDeleteCombinationCommand (el que usa la ficha de producto).
     * - Versiones anteriores, o si el comando no está disponible: Product::deleteAttributeCombination(),
     *   el método clásico de la ficha (hook deleteProductAttribute, Combination::delete() con su stock,
     *   precios específicos, fotos asignadas, carritos y packs, y reglas de catálogo).
     * En ambos casos PrestaShop vuelve a elegir la combinación por defecto si se borra la que lo era.
     */
    public function deleteCombinations($idProduct, array $ids)
    {
        $idProduct = (int) $idProduct;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return $this->fail($this->l('No has marcado ninguna combinación para borrar.'));
        }

        $db = Db::getInstance();
        $valid = $db->executeS('SELECT id_product_attribute FROM `' . _DB_PREFIX_ . 'product_attribute`
            WHERE id_product = ' . $idProduct . ' AND id_product_attribute IN (' . implode(',', $ids) . ')');
        $valid = is_array($valid) ? array_map('intval', array_column($valid, 'id_product_attribute')) : [];
        $errors = [];
        foreach (array_diff($ids, $valid) as $missing) {
            $errors[] = sprintf($this->l('La combinación #%d ya no existe o no es de este producto; se ha saltado.'), $missing);
        }
        if (!$valid) {
            return ['ok' => false, 'errors' => $errors, 'messages' => []];
        }

        $labels = [];
        foreach ($valid as $id) {
            $labels[$id] = $this->comboLabel($id);
        }

        // 1) Comando nativo de PS 8.1+
        $cmdClass = 'PrestaShop\\PrestaShop\\Core\\Domain\\Product\\Combination\\Command\\BulkDeleteCombinationCommand';
        $shopClass = 'PrestaShop\\PrestaShop\\Core\\Domain\\Shop\\ValueObject\\ShopConstraint';
        if (version_compare(_PS_VERSION_, '8.1.0', '>=') && class_exists($cmdClass) && class_exists($shopClass) && class_exists('PrestaShop\\PrestaShop\\Adapter\\SymfonyContainer')) {
            try {
                $container = call_user_func(['PrestaShop\\PrestaShop\\Adapter\\SymfonyContainer', 'getInstance']);
                if ($container && $container->has('prestashop.core.command_bus')) {
                    $constraint = Shop::getContext() == Shop::CONTEXT_ALL
                        ? call_user_func([$shopClass, 'allShops'])
                        : call_user_func([$shopClass, 'shop'], (int) $this->context->shop->id);
                    $container->get('prestashop.core.command_bus')->handle(new $cmdClass($idProduct, $valid, $constraint));
                }
            } catch (Exception $e) {
                // Lo que no haya podido borrar el comando lo intenta el método clásico de abajo
            } catch (Throwable $e) {
            }
        }

        // 2) Método clásico para lo que quede (o en versiones anteriores)
        $left = $db->executeS('SELECT id_product_attribute FROM `' . _DB_PREFIX_ . 'product_attribute`
            WHERE id_product = ' . $idProduct . ' AND id_product_attribute IN (' . implode(',', $valid) . ')');
        $left = is_array($left) ? array_map('intval', array_column($left, 'id_product_attribute')) : [];
        if ($left) {
            $product = new Product($idProduct);
            foreach ($left as $id) {
                try {
                    if (!$product->deleteAttributeCombination($id)) {
                        $errors[] = sprintf($this->l('%s (#%d): PrestaShop no ha podido borrarla.'), $labels[$id], $id);
                    }
                } catch (Exception $e) {
                    $errors[] = sprintf($this->l('%s (#%d): no se ha podido borrar (%s).'), $labels[$id], $id, $e->getMessage());
                }
            }
            Product::updateDefaultAttribute($idProduct);
        }

        $still = $db->executeS('SELECT id_product_attribute FROM `' . _DB_PREFIX_ . 'product_attribute`
            WHERE id_product = ' . $idProduct . ' AND id_product_attribute IN (' . implode(',', $valid) . ')');
        $still = is_array($still) ? array_map('intval', array_column($still, 'id_product_attribute')) : [];
        $deleted = array_diff($valid, $still);

        $employee = $this->context->employee;
        $who = $employee ? trim($employee->firstname . ' ' . $employee->lastname) . ' (#' . (int) $employee->id . ')' : '?';
        foreach ($deleted as $id) {
            PrestaShopLogger::addLog(
                sprintf('josracombinaciones: producto #%d, combinación #%d "%s" borrada por %s', $idProduct, $id, $labels[$id], $who),
                1,
                null,
                'Combination',
                $id,
                true,
                $employee ? (int) $employee->id : null
            );
        }

        $messages = [];
        if ($deleted) {
            $this->afterAttributeChange($idProduct, 0, []);
            $names = [];
            foreach ($deleted as $id) {
                $names[] = $labels[$id];
            }
            $messages[] = sprintf($this->l('%d combinaciones borradas: %s.'), count($deleted), implode('; ', $names));
        }

        return ['ok' => empty($errors), 'errors' => $errors, 'messages' => $messages];
    }

    protected function fail($msg)
    {
        return ['ok' => false, 'errors' => [$msg], 'messages' => []];
    }

    /**
     * Cachés, buscador, navegación por capas y aviso al resto de módulos.
     */
    protected function afterAttributeChange($idProduct, $idPa, array $attributeIds)
    {
        Product::flushPriceCache();
        if (method_exists('Product', 'resetStaticCache')) {
            Product::resetStaticCache();
        }
        Cache::clean('Product::*');
        Cache::clean('Combination::*');
        Cache::clean('StockAvailable::*');
        if (Configuration::get('PS_SMARTY_CACHE') && method_exists('Tools', 'clearSmartyCache')) {
            Tools::clearSmartyCache();
        }

        try {
            if ($idPa) {
                Hook::exec('actionAttributeCombinationSave', ['id_product_attribute' => (int) $idPa, 'id_attributes' => $attributeIds]);
            }
        } catch (Exception $e) {
            // un módulo de terceros no debe deshacer el cambio
        }

        try {
            Search::indexation(false, (int) $idProduct);
        } catch (Exception $e) {
            // el buscador se puede reconstruir desde Preferencias > Buscar
        }

        // ps_facetedsearch filtra por atributos leyendo product_attribute_combination en vivo;
        // basta con recalcular su índice de precios del producto y vaciar su caché de filtros.
        if (Module::isInstalled('ps_facetedsearch') && Module::isEnabled('ps_facetedsearch')) {
            try {
                $faceted = Module::getInstanceByName('ps_facetedsearch');
                if ($faceted && method_exists($faceted, 'indexProductPrices')) {
                    $faceted->indexProductPrices((int) $idProduct);
                }
                if ($faceted && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
                    $faceted->invalidateLayeredFilterBlockCache();
                }
            } catch (Exception $e) {
                // se puede reconstruir desde la configuración de ps_facetedsearch
            }
        }

        $this->afterProductChange($idProduct);
    }

    /* ------------------------------------------------------------------ */
    /*  Fotos                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Normaliza $_FILES['images'] (multiple) a una lista de archivos.
     */
    protected function normalizeFiles($files)
    {
        $out = [];
        if (!is_array($files) || !isset($files['name'])) {
            return $out;
        }
        if (!is_array($files['name'])) {
            return [$files];
        }
        foreach ($files['name'] as $i => $name) {
            $out[] = [
                'name' => $name,
                'type' => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i],
                'size' => $files['size'][$i],
            ];
        }

        return $out;
    }

    public function upload($idProduct, $files)
    {
        $idProduct = (int) $idProduct;
        $errors = [];
        $messages = [];
        $files = $this->normalizeFiles($files);
        if (!$files) {
            return ['ok' => false, 'errors' => [$this->l('No ha llegado ninguna foto. Puede que superen el tamaño máximo de subida del servidor (upload_max_filesize / post_max_size).')], 'messages' => []];
        }

        $product = new Product($idProduct, false, null, (int) $this->context->shop->id);
        $added = 0;

        foreach ($files as $file) {
            $name = isset($file['name']) ? $file['name'] : '?';
            if ((int) $file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = sprintf($this->l('%s: no se ha subido (código de error PHP %d; normalmente es que pesa más de lo que permite el servidor).'), $name, (int) $file['error']);
                continue;
            }
            $err = ImageManager::validateUpload($file, Tools::getMaxUploadSize());
            if ($err) {
                $errors[] = sprintf('%s: %s', $name, strip_tags($err));
                continue;
            }

            $tmp = tempnam(_PS_TMP_IMG_DIR_, 'jc_');
            if (!$tmp || !move_uploaded_file($file['tmp_name'], $tmp)) {
                $errors[] = sprintf($this->l('%s: no se ha podido mover al directorio temporal de imágenes (%s). Revisa los permisos de img/tmp.'), $name, _PS_TMP_IMG_DIR_);
                continue;
            }

            $image = new Image();
            $image->id_product = $idProduct;
            $image->position = Image::getHighestPosition($idProduct) + 1;
            $image->cover = Image::getCover($idProduct) ? false : true;
            $legend = [];
            foreach (Language::getIDs(false) as $idLang) {
                $legend[(int) $idLang] = Tools::substr(is_array($product->name) && isset($product->name[$idLang]) ? $product->name[$idLang] : '', 0, 128);
            }
            $image->legend = $legend;

            try {
                if (!$image->add()) {
                    throw new Exception($this->l('no se ha podido crear el registro de la imagen'));
                }
                $image->associateTo([(int) $this->context->shop->id]);
                $genError = $this->generateImageFiles($image, $tmp);
                if ($genError !== true) {
                    $image->delete();
                    throw new Exception($genError);
                }
                Hook::exec('actionWatermark', ['id_image' => (int) $image->id, 'id_product' => $idProduct]);
                ++$added;
            } catch (Exception $e) {
                $errors[] = sprintf($this->l('%s: %s.'), $name, $e->getMessage());
            }
            @unlink($tmp);
        }

        if ($added) {
            $messages[] = sprintf($this->l('%d fotos subidas. Ya puedes asignarlas a las combinaciones.'), $added);
            $this->afterProductChange($idProduct);
        }

        return ['ok' => empty($errors), 'errors' => $errors, 'messages' => $messages];
    }

    /**
     * Genera la imagen original y todas las miniaturas (más webp/avif/png si la tienda los tiene activados en PS 8+).
     *
     * @return true|string true o el motivo del fallo
     */
    protected function generateImageFiles(Image $image, $source)
    {
        $path = $image->getPathForCreation();
        if (!$path) {
            return $this->l('no se ha podido crear la carpeta de la imagen en img/p (revisa permisos)');
        }
        if (!ImageManager::checkImageMemoryLimit($source)) {
            return $this->l('la imagen es demasiado grande para la memoria de PHP; redúcela o sube memory_limit');
        }

        $error = 0;
        if (!ImageManager::resize($source, $path . '.jpg', null, null, 'jpg', false, $error)) {
            return sprintf($this->l('no se ha podido procesar la imagen (error %d de ImageManager); puede estar dañada o en un formato no admitido'), (int) $error);
        }

        $extraFormats = [];
        if (version_compare(_PS_VERSION_, '8.0.0', '>=')) {
            $conf = (string) Configuration::get('PS_IMAGE_FORMAT');
            foreach (explode(',', $conf) as $fmt) {
                $fmt = trim($fmt);
                if ($fmt === 'webp' && function_exists('imagewebp')) {
                    $extraFormats[] = 'webp';
                } elseif ($fmt === 'avif' && function_exists('imageavif')) {
                    $extraFormats[] = 'avif';
                } elseif ($fmt === 'png') {
                    $extraFormats[] = 'png';
                }
            }
        }

        foreach (ImageType::getImagesTypes('products') as $type) {
            $base = $path . '-' . stripslashes($type['name']);
            if (!ImageManager::resize($source, $base . '.jpg', (int) $type['width'], (int) $type['height'], 'jpg', false, $error)) {
                return sprintf($this->l('no se ha podido generar la miniatura "%s"'), $type['name']);
            }
            foreach ($extraFormats as $fmt) {
                ImageManager::resize($source, $base . '.' . $fmt, (int) $type['width'], (int) $type['height'], $fmt, true, $error);
            }
        }

        foreach ([_PS_TMP_IMG_DIR_ . 'product_mini_' . (int) $image->id_product . '.jpg',
            _PS_TMP_IMG_DIR_ . 'product_mini_' . (int) $image->id_product . '_' . (int) $this->context->shop->id . '.jpg', ] as $cached) {
            if (is_file($cached)) {
                @unlink($cached);
            }
        }

        return true;
    }

    public function setCover($idProduct, $idImage)
    {
        $idProduct = (int) $idProduct;
        if (!in_array((int) $idImage, $this->productImageIds($idProduct), true)) {
            return ['ok' => false, 'errors' => [$this->l('Esa foto ya no pertenece a este producto. Recarga la página.')], 'messages' => []];
        }
        Image::deleteCover($idProduct);
        $image = new Image((int) $idImage);
        $image->cover = true;
        if (!$image->update()) {
            return ['ok' => false, 'errors' => [$this->l('No se ha podido marcar la foto como portada.')], 'messages' => []];
        }
        foreach ([_PS_TMP_IMG_DIR_ . 'product_' . $idProduct . '.jpg', _PS_TMP_IMG_DIR_ . 'product_mini_' . $idProduct . '_' . (int) $this->context->shop->id . '.jpg'] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        $this->afterProductChange($idProduct);

        return ['ok' => true, 'errors' => [], 'messages' => [$this->l('Portada cambiada.')]];
    }

    public function setOrder($idProduct, array $ids)
    {
        $idProduct = (int) $idProduct;
        $valid = $this->productImageIds($idProduct);
        $ids = array_values(array_unique(array_intersect(array_map('intval', $ids), $valid)));
        // Las que no lleguen se quedan detrás, en su orden actual.
        foreach ($valid as $v) {
            if (!in_array($v, $ids, true)) {
                $ids[] = $v;
            }
        }
        $pos = 1;
        foreach ($ids as $idImage) {
            Db::getInstance()->update('image', ['position' => $pos], 'id_image = ' . (int) $idImage . ' AND id_product = ' . $idProduct);
            ++$pos;
        }
        $this->afterProductChange($idProduct);

        return ['ok' => true, 'errors' => [], 'messages' => [$this->l('Orden de fotos guardado.')]];
    }
}
