<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
use Magento\Framework\Component\ComponentRegistrar;

$name = 'Vendor_Dynamic';
ComponentRegistrar::register(ComponentRegistrar::MODULE, $name, __DIR__);
ComponentRegistrar::register(ComponentRegistrar::MODULE, 'Vendor_Elsewhere', __DIR__ . '/src');
ComponentRegistrar::register(ComponentRegistrar::THEME, 'frontend/Vendor/theme', __DIR__);
