<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

extract((new Trimex\ProfileController())->profile(), EXTR_SKIP);
