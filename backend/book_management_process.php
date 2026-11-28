<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

$catalog = new Trimex\CatalogController();
extract($catalog->inventory(), EXTR_SKIP);
