-- Owner-proposed InternPilih demo dates, NOT confirmed official UiTM deadlines.
-- Preserve opening date, internship period, response-period setting and every account.
DO $$ BEGIN
  IF (SELECT count(*) FROM public.system_settings WHERE setting_key IN ('main_offer_deadline','placement_confirmation_deadline','document_completion_deadline')) <> 3 THEN
    RAISE EXCEPTION 'Expected deadline settings missing; inspect before applying';
  END IF;
END $$;
UPDATE public.system_settings SET setting_value = CASE setting_key
  WHEN 'main_offer_deadline' THEN '2027-02-28'
  WHEN 'placement_confirmation_deadline' THEN '2027-03-04'
  WHEN 'document_completion_deadline' THEN '2027-03-08' END
WHERE setting_key IN ('main_offer_deadline','placement_confirmation_deadline','document_completion_deadline');
