-- Pre-internship only; existing optional/legacy uploads and all accounts are retained.
ALTER TABLE public.documents ADD COLUMN IF NOT EXISTS review_reason text NULL;
ALTER TABLE public.documents DROP CONSTRAINT IF EXISTS documents_doc_type_check;
ALTER TABLE public.documents ADD CONSTRAINT documents_doc_type_check
  CHECK (doc_type IN ('offer_letter','bli_02','uitm_agreement','aku_janji','agreement','student_id','supervisor_letter','other'));

-- UiTM LI briefing (13 November 2026), p3: 15 March–18 June 2027, 14 weeks.
-- All other settings/deadlines intentionally retain their existing values.
DO $$ BEGIN
  IF NOT EXISTS (SELECT 1 FROM public.system_settings WHERE setting_key='internship_start_date' AND setting_value='2027-03-15')
     OR NOT EXISTS (SELECT 1 FROM public.system_settings WHERE setting_key='internship_end_date') THEN
    RAISE EXCEPTION 'Expected internship-cycle settings missing or changed; inspect before proceeding';
  END IF;
END $$;
UPDATE public.system_settings SET setting_value='2027-06-18' WHERE setting_key='internship_end_date';
