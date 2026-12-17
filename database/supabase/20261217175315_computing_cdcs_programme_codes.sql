-- Verified prefix changes only. Run atomically; no account, name, offer, assignment, ACL or schema changes.
-- Six unverified codes are intentionally excluded: CS243 CS244 CS247 CS250 CS261 CS262.
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='30s';
LOCK TABLE public.academic_programmes, public.academic_offerings, public.academic_historical_offerings,
 public.academic_programme_aliases, public.academic_coordinator_mappings, public.students,
 public.student_registration_requests, public.coordinator_registration_requests, public.opportunity_programmes
 IN SHARE ROW EXCLUSIVE MODE;
CREATE TEMP TABLE _cdcs_map(old_code text PRIMARY KEY,new_code text UNIQUE NOT NULL,source_url text NOT NULL) ON COMMIT DROP;
INSERT INTO _cdcs_map VALUES ('CS110','CDCS110','https://a.uitm.edu.my/SubjectGroup/show/86'),
('CS111','CDCS111','https://a.uitm.edu.my/SubjectGroup/show/86'),
('CS112','CDCS112','https://a.uitm.edu.my/SubjectGroup/show/86'),
('CS143','CDCS143','https://a.uitm.edu.my/SubjectGroup/show/86'),
('CS230','CDCS230','https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7'),
('CS240','CDCS240','https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7'),
('CS241','CDCS241','https://a.uitm.edu.my/SubjectGroup/show/41'),
('CS242','CDCS242','https://a.uitm.edu.my/SubjectGroup/show/41'),
('CS245','CDCS245','https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7'),
('CS246','CDCS246','https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7'),
('CS248','CDCS248','https://a.uitm.edu.my/SubjectGroup/show/41'),
('CS249','CDCS249','https://a.uitm.edu.my/SubjectGroup/show/41'),
('CS251','CDCS251','https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7'),
('CS253','CDCS253','https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7'),
('CS255','CDCS255','https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7'),
('CS259','CDCS259','https://news.uitm.edu.my/2026/07/program-sulam-smartlearn-ai-marketing-perkasa-literasi-ai-komuniti-kampung-budiman/'),
('CS264','CDCS264','https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7'),
('CS266','CDCS266','https://news.uitm.edu.my/2025/05/perbincangan-meja-bulat-bersama-akademia-dan-industri-perkukuh-program-sistem-maklumat/'),
('CS267','CDCS267','https://a.uitm.edu.my/SubjectGroup/show/41'),
('CS270','CDCS270','https://terengganu.uitm.edu.my/index.php/en/component/sppagebuilder/?id=698&view=page'),
('CS290','CDCS290','https://a.uitm.edu.my/SubjectGroup/show/41'),
('CS291','CDCS291','https://a.uitm.edu.my/SubjectGroup/show/41');
DO $$ BEGIN
 IF EXISTS(SELECT 1 FROM _cdcs_map m LEFT JOIN public.academic_programmes p ON p.code=m.old_code LEFT JOIN public.academic_programmes n ON n.code=m.new_code
   WHERE (p.code IS NULL AND n.code IS NULL) OR (p.code IS NOT NULL AND n.code IS NOT NULL)
    OR COALESCE(p.unit_name,n.unit_name)<>'Fakulti Sains Komputer dan Matematik') THEN
   RAISE EXCEPTION 'Missing, duplicate or wrong-faculty programme identity; migration aborted';
 END IF;
END $$;
-- Copy every parent field unchanged, then move foreign keys before removing the old key.
INSERT INTO public.academic_programmes
 SELECT (jsonb_populate_record(NULL::public.academic_programmes,to_jsonb(p)||jsonb_build_object('code',m.new_code))).*
 FROM public.academic_programmes p JOIN _cdcs_map m ON p.code=m.old_code;
UPDATE public.academic_offerings t SET programme_code=m.new_code FROM _cdcs_map m WHERE t.programme_code=m.old_code;
UPDATE public.academic_historical_offerings t SET programme_code=m.new_code FROM _cdcs_map m WHERE t.programme_code=m.old_code;
UPDATE public.academic_programme_aliases t SET programme_code=m.new_code FROM _cdcs_map m WHERE t.programme_code=m.old_code;
UPDATE public.academic_coordinator_mappings t SET programme_code=m.new_code FROM _cdcs_map m WHERE t.programme_code=m.old_code;
UPDATE public.student_registration_requests t SET programme_code=m.new_code FROM _cdcs_map m WHERE t.programme_code=m.old_code;
UPDATE public.students t SET programme_code=m.new_code FROM _cdcs_map m WHERE t.programme_code=m.old_code;
UPDATE public.coordinator_registration_requests r SET programme_codes=(
 SELECT jsonb_agg(COALESCE(m.new_code,v.code) ORDER BY v.ord)
 FROM jsonb_array_elements_text(r.programme_codes) WITH ORDINALITY v(code,ord)
 LEFT JOIN _cdcs_map m ON m.old_code=v.code)
 WHERE EXISTS(SELECT 1 FROM jsonb_array_elements_text(r.programme_codes) v(code) JOIN _cdcs_map m ON m.old_code=v.code);
-- Only code-only labels or an exact code followed by a label separator qualify. Names and subjects are untouched.
UPDATE public.opportunity_programmes p SET programme=m.new_code||substr(p.programme,length(m.old_code)+1),
 programme_normalized=CASE WHEN p.programme_normalized=lower(m.old_code) THEN lower(m.new_code)
 WHEN p.programme_normalized LIKE lower(m.old_code)||' %' THEN lower(m.new_code)||substr(p.programme_normalized,length(m.old_code)+1)
 ELSE p.programme_normalized END
 FROM _cdcs_map m WHERE p.programme=m.old_code OR p.programme ~ ('^'||m.old_code||'[[:space:]]+[—–-][[:space:]]+');
INSERT INTO public.academic_programme_aliases(programme_code,alias,source_url)
 SELECT new_code,old_code,source_url FROM _cdcs_map ON CONFLICT DO NOTHING;
DELETE FROM public.academic_programmes p USING _cdcs_map m WHERE p.code=m.old_code;
DO $$ BEGIN
 IF (SELECT count(*) FROM public.academic_programmes p JOIN _cdcs_map m ON p.code=m.new_code)<>22 THEN
   RAISE EXCEPTION 'Incomplete programme migration';
 END IF;
END $$;
