CREATE TABLE IF NOT EXISTS anggota (
  route_id VARCHAR(10) PRIMARY KEY,
  nim VARCHAR(15) NOT NULL,
  nama VARCHAR(100) NOT NULL
);

INSERT INTO anggota (route_id, nim, nama) VALUES
  ('m0', '103012400356', 'Faizul ''Afiat'),
  ('m1', '103012430017', 'Raynar Khalid Mahardika Sumarno'),
  ('m2', '103012400081', 'Aryo Dwipa Maulana'),
  ('m3', '103012430044', 'Zakiyah Nabilah Az Zahra'),
  ('m4', '103012430064', 'Annisa Roslina Anwar')
ON CONFLICT (route_id) DO UPDATE
  SET nim = EXCLUDED.nim, nama = EXCLUDED.nama;

CREATE TABLE IF NOT EXISTS pertanyaan (
  id SERIAL PRIMARY KEY,
  route_id VARCHAR(10) NOT NULL REFERENCES anggota(route_id),
  site_id VARCHAR(10) NOT NULL REFERENCES anggota(route_id),
  nama VARCHAR(100) NOT NULL,
  email VARCHAR(254),
  topik VARCHAR(60) NOT NULL DEFAULT 'Umum',
  isi TEXT NOT NULL,
  upvote INT NOT NULL DEFAULT 0 CHECK (upvote >= 0),
  disembunyikan BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Migrate existing rows: historically route_id was the only site identity.
ALTER TABLE pertanyaan ADD COLUMN IF NOT EXISTS site_id VARCHAR(10);
UPDATE pertanyaan SET site_id = route_id WHERE site_id IS NULL;
ALTER TABLE pertanyaan ALTER COLUMN site_id SET NOT NULL;
ALTER TABLE pertanyaan ADD COLUMN IF NOT EXISTS email VARCHAR(254);
ALTER TABLE pertanyaan ADD COLUMN IF NOT EXISTS topik VARCHAR(60) NOT NULL DEFAULT 'Umum';

DO $$
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM pg_constraint
    WHERE conname = 'pertanyaan_site_id_fkey'
      AND conrelid = 'pertanyaan'::regclass
  ) THEN
    ALTER TABLE pertanyaan
      ADD CONSTRAINT pertanyaan_site_id_fkey
      FOREIGN KEY (site_id) REFERENCES anggota(route_id);
  END IF;
END $$;

CREATE TABLE IF NOT EXISTS jawaban (
  id SERIAL PRIMARY KEY,
  pertanyaan_id INT NOT NULL REFERENCES pertanyaan(id) ON DELETE CASCADE,
  site_id VARCHAR(10) NOT NULL REFERENCES anggota(route_id),
  route_id VARCHAR(10) NOT NULL REFERENCES anggota(route_id),
  isi TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Keep legacy answers in the same Q&A space as their parent question.
ALTER TABLE jawaban ADD COLUMN IF NOT EXISTS site_id VARCHAR(10);
UPDATE jawaban j
SET site_id = p.site_id
FROM pertanyaan p
WHERE j.pertanyaan_id = p.id AND j.site_id IS NULL;
ALTER TABLE jawaban ALTER COLUMN site_id SET NOT NULL;

DO $$
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM pg_constraint
    WHERE conname = 'jawaban_site_id_fkey'
      AND conrelid = 'jawaban'::regclass
  ) THEN
    ALTER TABLE jawaban
      ADD CONSTRAINT jawaban_site_id_fkey
      FOREIGN KEY (site_id) REFERENCES anggota(route_id);
  END IF;
END $$;

CREATE TABLE IF NOT EXISTS php_sessions (
  id VARCHAR(128) PRIMARY KEY,
  data TEXT NOT NULL,
  last_activity INT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_pertanyaan_urut ON pertanyaan (upvote DESC, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_pertanyaan_site_urut ON pertanyaan (site_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_pertanyaan_site_populer ON pertanyaan (site_id, upvote DESC, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_jawaban_pertanyaan ON jawaban (pertanyaan_id);
CREATE INDEX IF NOT EXISTS idx_jawaban_site_pertanyaan ON jawaban (site_id, pertanyaan_id);
CREATE INDEX IF NOT EXISTS idx_php_sessions_last_activity ON php_sessions (last_activity);

GRANT USAGE ON SCHEMA public TO app_local;
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO app_local;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO app_local;