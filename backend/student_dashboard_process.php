<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

extract((new Trimex\DashboardController())->student(), EXTR_SKIP);
