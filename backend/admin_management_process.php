<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

extract((new Trimex\AdminManagementController())->admins(), EXTR_SKIP);
