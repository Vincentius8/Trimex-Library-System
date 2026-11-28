<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

extract((new Trimex\DashboardController())->admin(), EXTR_SKIP);
