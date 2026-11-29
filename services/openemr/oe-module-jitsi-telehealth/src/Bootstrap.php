<?php

/**
 * Wires the Jitsi telehealth integration into OpenEMR events:
 *
 *  - Calendar appointment dialog (clinician side): a "Start video visit"
 *    button below the patient field for video-visit appointments.
 *  - Patient portal home (patient side): a "Join video visit" button on the
 *    upcoming appointment card, via a Twig template override.
 *
 * @package   Scalable-Telemedicine-Platform
 * @license   GNU General Public License 3
 */

namespace Telemedicine\OpenEMR\Modules\JitsiTelehealth;

use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Events\Appointments\AppointmentRenderEvent;
use OpenEMR\Events\Core\TwigEnvironmentEvent;
use OpenEMR\Events\PatientPortal\AppointmentFilterEvent;
use OpenEMR\Services\AppointmentService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Loader\FilesystemLoader;

final class Bootstrap
{
    private readonly JitsiRoomService $rooms;

    /** @var array<int, bool> */
    private array $videoCategoryCache = [];

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly JitsiConfig $config,
    ) {
        $this->rooms = new JitsiRoomService($config);
    }

    public function subscribeToEvents(): void
    {
        if (!$this->config->isComplete()) {
            error_log('oe-module-jitsi-telehealth: JITSI_PUBLIC_URL, JITSI_JWT_APP_ID and JITSI_JWT_APP_SECRET must be set; module inactive.');
            return;
        }
        $this->eventDispatcher->addListener(AppointmentRenderEvent::RENDER_BELOW_PATIENT, $this->renderProviderLaunchButton(...));
        $this->eventDispatcher->addListener(AppointmentFilterEvent::EVENT_NAME, $this->addPortalJoinUrl(...));
        $this->eventDispatcher->addListener(TwigEnvironmentEvent::EVENT_CREATED, $this->addTemplateOverrides(...));
    }

    public function renderProviderLaunchButton(AppointmentRenderEvent $event): void
    {
        $appt = $event->getAppt();
        if (empty($appt['pc_eid']) || !$this->isVideoVisit((int) ($appt['pc_catid'] ?? 0))) {
            return;
        }

        echo "<div class='mt-2 jitsi-telehealth'>";
        if (AppointmentService::isCheckOutStatus($appt['pc_apptstatus'] ?? '')) {
            echo "<button type='button' class='btn btn-secondary' disabled><i class='fa fa-video mr-1'></i>"
                . xlt('Video visit ended') . "</button>";
        } elseif (!$this->rooms->isJoinable($appt)) {
            echo "<button type='button' class='btn btn-secondary' disabled><i class='fa fa-video mr-1'></i>"
                . xlt('Video visit not open') . "</button>"
                . "<small class='d-block text-muted'>"
                . text(sprintf(
                    xl('The room opens %d minutes before the appointment and closes %d minutes after it ends.'),
                    $this->config->joinWindowBeforeMinutes,
                    $this->config->joinWindowAfterMinutes
                ))
                . "</small>";
        } else {
            $session = SessionWrapperFactory::getInstance()->getActiveSession();
            $userId = (int) $session->get('authUserID');
            $user = sqlQuery('SELECT fname, lname, email FROM users WHERE id = ?', [$userId]) ?: [];
            $name = trim(($user['fname'] ?? '') . ' ' . ($user['lname'] ?? '')) ?: (string) $session->get('authUser');
            $url = $this->rooms->joinUrl($appt, $name, 'provider-' . $userId, $user['email'] ?? null);
            echo "<a class='btn btn-primary' target='_blank' rel='noopener' href='" . attr($url) . "'>"
                . "<i class='fa fa-video mr-1'></i>" . xlt('Start video visit') . "</a>";
        }
        echo "</div>";
    }

    public function addPortalJoinUrl(AppointmentFilterEvent $event): void
    {
        $record = $event->getDbRecord();
        $appointment = $event->getAppointment();
        $appointment['jitsiJoinUrl'] = null;

        if (
            $this->isVideoVisit((int) ($record['pc_catid'] ?? 0))
            && !AppointmentService::isCheckOutStatus($record['pc_apptstatus'] ?? '')
            && $this->rooms->isJoinable($record)
        ) {
            $name = trim(($record['fname'] ?? '') . ' ' . ($record['lname'] ?? ''));
            $appointment['jitsiJoinUrl'] = $this->rooms->joinUrl(
                $record,
                $name !== '' ? $name : xl('Patient'),
                'patient-' . ($record['pid'] ?? ''),
                $record['email'] ?? null
            );
        }
        $event->setAppointment($appointment);
    }

    public function addTemplateOverrides(TwigEnvironmentEvent $event): void
    {
        $loader = $event->getTwigEnvironment()->getLoader();
        if ($loader instanceof FilesystemLoader) {
            $loader->prependPath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'templates');
        }
    }

    private function isVideoVisit(int $catId): bool
    {
        if ($catId <= 0) {
            return false;
        }
        if (!array_key_exists($catId, $this->videoCategoryCache)) {
            $row = sqlQuery(
                'SELECT pc_catid FROM openemr_postcalendar_categories WHERE pc_catid = ? AND pc_constant_id = ? AND pc_active = 1',
                [$catId, $this->config->categoryConstant]
            );
            $this->videoCategoryCache[$catId] = !empty($row);
        }
        return $this->videoCategoryCache[$catId];
    }
}
