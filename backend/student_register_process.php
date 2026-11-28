<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

extract((new Trimex\RegistrationController())->registerStudent(), EXTR_SKIP);
