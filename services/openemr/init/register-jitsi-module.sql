-- Idempotent post-install configuration for OpenEMR, run by the emr-init job
-- once OpenEMR's own installer has created the schema.

-- 1. Register and enable the custom module (same effect as Admin > Modules >
--    Manage Modules > Register, Install, Enable).
INSERT INTO modules (mod_name, mod_directory, mod_parent, mod_type, mod_active, mod_ui_name,
                     mod_relative_link, mod_ui_order, mod_ui_active, mod_description,
                     mod_nick_name, mod_enc_menu, directory, date, sql_run, type, sql_version, acl_version)
SELECT 'Jitsi Telehealth', 'oe-module-jitsi-telehealth', '', '', 1, 'Jitsi Telehealth',
       '', 0, 0, 'Video visits through a self-hosted Jitsi Meet server',
       '', 'no', '', NOW(), 1, 0, '', ''
WHERE NOT EXISTS (SELECT 1 FROM modules WHERE mod_directory = 'oe-module-jitsi-telehealth');

UPDATE modules SET mod_active = 1 WHERE mod_directory = 'oe-module-jitsi-telehealth';

-- 2. Appointment category that marks an appointment as a video visit.
INSERT INTO openemr_postcalendar_categories
  (pc_constant_id, pc_catname, pc_catcolor, pc_catdesc, pc_recurrtype, pc_enddate, pc_recurrspec,
   pc_recurrfreq, pc_duration, pc_end_date_flag, pc_end_date_type, pc_end_date_freq, pc_end_all_day,
   pc_dailylimit, pc_cattype, pc_active, pc_seq, aco_spec)
SELECT 'jitsi_video_visit', 'Video Visit', '#b3e5fc', 'Telehealth consultation over Jitsi Meet', 0, NULL,
       'a:5:{s:17:"event_repeat_freq";s:1:"0";s:22:"event_repeat_freq_type";s:1:"0";s:19:"event_repeat_on_num";s:1:"1";s:19:"event_repeat_on_day";s:1:"0";s:20:"event_repeat_on_freq";s:1:"0";}',
       0, 1800, 0, 0, 0, 0, 0, 0, 1, 20, 'encounters|notes'
WHERE NOT EXISTS (SELECT 1 FROM openemr_postcalendar_categories WHERE pc_constant_id = 'jitsi_video_visit');

-- 3. Turn on the patient portal so patients can join their visits.
--    @portal_url is set by the init script from EMR_HOST / PUBLIC_HTTP_PORT.
REPLACE INTO globals (gl_name, gl_index, gl_value) VALUES ('portal_onsite_two_enable', 0, '1');
REPLACE INTO globals (gl_name, gl_index, gl_value) VALUES ('portal_onsite_two_address', 0, @portal_url);
