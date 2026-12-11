-- Doze Cosméticos · migração 001: NFC-e real pelo BrasilNFE
-- Para bancos criados ANTES desta mudança. Importar UMA vez pelo phpMyAdmin (selecione o banco > Importar).
-- Bancos novos já recebem estas colunas pelo schema.sql. Se aparecer "Duplicate column", a migração já foi feita.

ALTER TABLE vendas
  ADD COLUMN nfce_status VARCHAR(12) NULL AFTER nfce,
  ADD COLUMN nfce_serie VARCHAR(5) NULL AFTER nfce_status,
  ADD COLUMN nfce_chave CHAR(44) NULL AFTER nfce_serie,
  ADD COLUMN nfce_protocolo VARCHAR(20) NULL AFTER nfce_chave,
  ADD COLUMN nfce_ambiente TINYINT NULL AFTER nfce_protocolo,
  ADD COLUMN nfce_motivo VARCHAR(500) NULL AFTER nfce_ambiente,
  ADD COLUMN nfce_em DATETIME NULL AFTER nfce_motivo,
  ADD COLUMN nfce_tentativas INT NOT NULL DEFAULT 0 AFTER nfce_em;
