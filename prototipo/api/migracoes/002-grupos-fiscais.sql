-- Doze Cosméticos · migração 002: grupos fiscais (dados da nota fiscal por tipo de produto)
-- Aplicada AUTOMATICAMENTE pelo site (api/migracoes.php) na primeira chamada depois da publicação.
-- Cada comando pode rodar de novo sem estragar: "já existe" é ignorado.
--
-- Grupo fiscal = regra tributária de um tipo de produto (ex.: "Maquiagem com ST"), definida com a contadora:
-- CFOP, CSOSN, CEST e CST de PIS/COFINS. O produto guarda só o NCM e o grupo.

CREATE TABLE IF NOT EXISTS grupos_fiscais (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  cfop CHAR(4) NOT NULL,
  csosn VARCHAR(4) NOT NULL,
  cest CHAR(7) NULL,
  pis_cofins_cst CHAR(2) NOT NULL,
  cod_tributacao VARCHAR(40) NULL,
  ncm_padrao CHAR(8) NULL,
  criado_em DATETIME NOT NULL,
  atualizado_em DATETIME NOT NULL,
  UNIQUE KEY uk_grupos_fiscais_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE produtos ADD COLUMN ncm CHAR(8) NULL AFTER fiscal;

ALTER TABLE produtos ADD COLUMN grupo_fiscal_id INT UNSIGNED NULL AFTER ncm;

ALTER TABLE produtos ADD CONSTRAINT fk_produtos_grupo_fiscal FOREIGN KEY (grupo_fiscal_id) REFERENCES grupos_fiscais(id) ON DELETE SET NULL;

-- Aproveita o NCM do campo antigo "NCM / CFOP" (ex.: "3304.10.00 / 5102") quando ele tem 8 números.
-- Atenção: o cadastro vinha com "3304.10.00 / 5102" PRÉ-PREENCHIDO; confira os NCMs depois.
UPDATE produtos SET ncm = REPLACE(REPLACE(TRIM(SUBSTRING_INDEX(fiscal, '/', 1)), '.', ''), ' ', '')
  WHERE ncm IS NULL AND fiscal IS NOT NULL
    AND CHAR_LENGTH(REPLACE(REPLACE(TRIM(SUBSTRING_INDEX(fiscal, '/', 1)), '.', ''), ' ', '')) = 8;
