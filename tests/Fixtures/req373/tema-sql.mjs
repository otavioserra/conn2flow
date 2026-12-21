// REQ-373: SQL (MariaDB/MySQL) que põe no catálogo do Lab o tema fictício do aceite e o controle negativo.
// node tests/Fixtures/req373/tema-sql.mjs [A|I]   (I = desativa os dois sem apagar)
import fs from 'node:fs';
const status = process.argv[2] === 'I' ? 'I' : 'A', q = (s) => `'${s.replace(/\\/g, '\\\\').replace(/'/g, "''")}'`;
const css = (f) => fs.readFileSync(new URL(`./${f}.css`, import.meta.url), 'utf8').replace(/\r\n/g, '\n');
const trocar = ' ON DUPLICATE KEY UPDATE name=VALUES(name), css=VALUES(css), status=VALUES(status), project=VALUES(project);';
for (const [id, nome] of [['marca', 'Marca Fictícia'], ['marca-negativa', 'Marca Fictícia (negativa)']]) {
  console.log(`INSERT INTO themes (owner,id,name,contexts,css,status,project) VALUES ('ficticio','${id}',${q(`${nome} (global)`)},'admin',${q(css(id))},'${status}','ficticio')${trocar}`);
  console.log(`INSERT INTO themes_languages (owner,language,id,name,css,status,project) VALUES ('ficticio','pt-br','${id}',${q(`${nome} (português)`)},${q(css(`${id}.pt-br`))},'${status}','ficticio')${trocar}`);
}
