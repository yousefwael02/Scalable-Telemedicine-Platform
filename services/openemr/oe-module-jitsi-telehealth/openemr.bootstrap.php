<?php

/**
 * Jitsi Telehealth module bootstrap.
 *
 * OpenEMR includes this file on every request once the module is active
 * (row in the `modules` table with mod_active = 1). It registers the module
 * namespace and subscribes to the appointment / patient portal events.
 *
 * @package   Scalable-Telemedicine-Platform
 * @license   GNU General Public License 3
 */

namespace Telemedicine\OpenEMR\Modules\JitsiTelehealth;

/**
 * @var \OpenEMR\Core\ModulesClassLoader $classLoader injected by OpenEMR
 * @var \Symfony\Component\EventDispatcher\EventDispatcherInterface $eventDispatcher injected by OpenEMR
 */
$classLoader->registerNamespaceIfNotExists(
    'Telemedicine\\OpenEMR\\Modules\\JitsiTelehealth\\',
    __DIR__ . DIRECTORY_SEPARATOR . 'src'
);

$bootstrap = new Bootstrap($eventDispatcher, JitsiConfig::fromEnvironment());
$bootstrap->subscribeToEvents();
