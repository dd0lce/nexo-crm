-- Para una BD ya instalada: conserva los datos (schema.sql borra y recrea todo). Ejecutar una sola vez.
ALTER TABLE notas
  MODIFY contacto_id INT UNSIGNED NULL,
  ADD empresa_id INT UNSIGNED NULL AFTER contacto_id,
  ADD CONSTRAINT fk_notas_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE;

ALTER TABLE archivos
  MODIFY contacto_id INT UNSIGNED NULL,
  ADD empresa_id INT UNSIGNED NULL AFTER contacto_id,
  ADD CONSTRAINT fk_arch_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE;
