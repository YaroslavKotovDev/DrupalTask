<?php

$projectRoot = dirname(__DIR__, 5);
$autoloader = require $projectRoot . '/vendor/autoload.php';
$autoloader->addPsr4('Drupal\\glossary_tooltip\\', dirname(__DIR__, 1) . '/src/');
