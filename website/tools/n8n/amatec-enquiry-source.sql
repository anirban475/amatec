-- marketing_analytics: Amatec only. Run once.
CREATE TABLE IF NOT EXISTS amatec_enquiry_source (
  id bigserial PRIMARY KEY,
  brand text NOT NULL DEFAULT 'Amatec' CHECK (brand = 'Amatec'),
  kind text NOT NULL CHECK (kind IN ('form','booking','test')),
  ref text, booking_uid text, booking_start text, event_slug text,
  received_at timestamptz NOT NULL DEFAULT now(),
  consent text, page text, summary text,
  UNIQUE (kind, ref)
);
-- ft_ = first touch, lt_ = last touch
DO $$ DECLARE p text; c text; BEGIN
  FOREACH p IN ARRAY ARRAY['ft_','lt_'] LOOP
    FOREACH c IN ARRAY ARRAY['channel','source','medium','campaign','term','content','ai','landing','referrer','click_id_type','click_id'] LOOP
      EXECUTE format('ALTER TABLE amatec_enquiry_source ADD COLUMN IF NOT EXISTS %I text', p||c);
    END LOOP;
  END LOOP;
END $$;
CREATE INDEX IF NOT EXISTS amatec_enquiry_source_received ON amatec_enquiry_source (received_at);
-- The "Leads Database" credential connects to the leads DB, which reaches this table through a postgres_fdw foreign table of the same name (server analytics_server).
