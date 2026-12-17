-- Owner-authorized DEMO coordinator assignment, not academic supervision or verified lecturer identity.
DO $$
DECLARE target_id bigint;
BEGIN
  SELECT a.user_id INTO STRICT target_id FROM public.admins a JOIN public.users u ON u.id=a.user_id
  WHERE a.staff_id='990017' AND u.role='admin' AND u.name LIKE 'Zaid%DEMO Coordinator%'
    AND a.campus='Arau' AND a.faculty='Fakulti Sains Komputer dan Matematik' AND a.programme IS NULL;
  IF NOT EXISTS (SELECT 1 FROM public.coordinator_registration_reviewers WHERE user_id=target_id) THEN
    RAISE EXCEPTION 'Expected existing DEMO reviewer missing; inspect account before assigning';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM public.academic_offerings o JOIN public.academic_programmes p ON p.code=o.programme_code
      WHERE o.campus_name='Arau' AND p.code='CS251' AND p.unit_name='Fakulti Sains Komputer dan Matematik') THEN
    RAISE EXCEPTION 'Expected Arau CS251 catalogue offering missing';
  END IF;
  IF EXISTS (SELECT 1 FROM public.academic_coordinator_mappings WHERE campus_name='Arau' AND programme_code='CS251' AND admin_user_id<>target_id)
    OR EXISTS (SELECT 1 FROM public.admins a JOIN public.academic_programmes p ON lower(btrim(p.name))=lower(btrim(a.programme))
      WHERE a.campus='Arau' AND a.faculty=p.unit_name AND p.code='CS251' AND a.user_id<>target_id) THEN
    RAISE EXCEPTION 'Conflicting Arau CS251 coordinator; do not overwrite another assignment';
  END IF;
  IF EXISTS (SELECT 1 FROM public.academic_coordinator_mappings WHERE admin_user_id=target_id AND programme_code='CS251'
    AND (campus_name<>'Arau' OR admin_faculty<>'Fakulti Sains Komputer dan Matematik' OR admin_programme<>'')) THEN
    RAISE EXCEPTION 'Existing mapping differs; inspect rather than overwrite';
  END IF;
  INSERT INTO public.academic_coordinator_mappings(admin_user_id,programme_code,campus_name,admin_faculty,admin_programme,source_url)
    VALUES(target_id,'CS251','Arau','Fakulti Sains Komputer dan Matematik','',
      'InternPilih owner-authorized DEMO assignment 2026-12-17: Arau/CS251, staff 990017; not verified lecturer identity')
    ON CONFLICT (admin_user_id,programme_code) DO NOTHING;
END $$;
-- No existing production students at the reviewed checkpoint. No account/permission/supervisor update.
-- Future registrations use the explicit mapping; any bounded existing-student backfill is separately verified.
