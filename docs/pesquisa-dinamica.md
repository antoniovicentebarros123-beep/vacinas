# Contrato da pesquisa dinâmica

O componente `public/assets/js/pesquisa-dinamica.js` é activado por atributos
`data-pesquisa-*` no formulário de pesquisa. O formulário continua a usar GET
normal quando JavaScript está desactivado.

## Pedido

O cliente envia um pedido `GET` para `public/api/pesquisa.php` com:

- `modulo`: identificador presente na lista branca do helper;
- `q`: termo de pesquisa, com pelo menos dois caracteres ou apenas dígitos.

O endpoint valida a sessão e a permissão própria do módulo. A pesquisa é só de
leitura; pedidos inválidos devolvem JSON com `400`, sessão inválida com `401`,
permissão insuficiente com `403` e método não permitido com `405`. As respostas
incluem `Cache-Control: no-store` e `Referrer-Policy: same-origin`.

## Resposta de listagem

Em sucesso, a resposta é um fragmento HTML de linhas `<tr>`, produzido pelos
mesmos partials usados na listagem inicial:

| `modulo` | Permissão | Conteúdo das linhas |
| --- | --- | --- |
| `criancas` | `pesquisa.criancas` | Nome, processo, cartão, nascimento, encarregado, telefone e acções já mostrados na listagem |
| `encarregados` | `pesquisa.encarregados` | Nome, parentesco, telefones, bairro e acções já mostrados na listagem |
| `utilizadores` | `pesquisa.utilizadores` | Nome, utilizador, perfil, estado, último acesso e acções já mostrados na gestão |

Os campos de dados são escapados nos partials. `X-Resultado-Total`,
`X-Resultado-Mostrado` e `X-Resultado-Tem-Mais` descrevem o total encontrado,
as linhas incluídas e a existência de mais resultados. O limite é 50 linhas
no endpoint.

Os módulos de crianças e encarregados usam a sessão principal. O módulo de
funcionários usa a sessão independente da gestão.

## Plano de execução e limite operacional

No schema actual, crianças têm índices em `numero_processo` e
`(nome, data_nascimento)`; encarregados têm índices em `nome` e `telefone`;
utilizadores têm índice único em `utilizador`, mas não em `nome`.

O `EXPLAIN` representativo no XAMPP após os testes, com 187 crianças,
187 encarregados e 8 utilizadores, mostrou:

| Consulta | Plano observado |
| --- | --- |
| Crianças | varrimento de 187 linhas em `criancas` (`ALL`) e procura da criança ligada por PK em `encarregados` (`eq_ref`, 1 linha); ordenação com `filesort` |
| Encarregados | varrimento de 187 linhas (`ALL`); ordenação com `filesort` |
| Utilizadores | varrimento de 8 linhas (`ALL`); ordenação com `filesort` |

O `LIKE '% termo%'` não pode usar um índice B-tree convencional. Não se cria
migração nesta fase: o volume observado é baixo e as cláusulas alternativas
com prefixo/contém tornam os índices existentes insuficientes para o optimizador
escolher uma pesquisa indexada. Fica definido como limite de reavaliação
10.000 registos por tabela ou latência p95 superior a 200 ms, o que ocorrer
primeiro; nesse ponto deverá ser medido novamente antes de propor índice
normalizado ou pesquisa de texto completo.

## Correspondência

As consultas usam prepared statements e colunas SQL fixas. Cada palavra do
termo tem de corresponder ao início do nome, ao início de uma palavra, ou aos
campos de identificação/contacto permitidos para o módulo. A collation
`utf8mb4_unicode_ci` torna a pesquisa de nomes insensível a maiúsculas e
acentos. Os caracteres `%`, `_` e `\\` são escapados para serem tratados como
literais. O número de processo é pesquisado por prefixo e a correspondência
exacta tem prioridade.
