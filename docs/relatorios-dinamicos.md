# Filtros dinâmicos dos relatórios

O formulário GET de `public/relatorios.php` continua funcional sem JavaScript.
Com JavaScript, cada alteração dos filtros envia imediatamente um GET para
`public/api/relatorio.php`; pedidos anteriores são cancelados e o URL da página
e a ligação de exportação acompanham os filtros activos.

O endpoint aceita apenas os tipos de relatório conhecidos, verifica a sessão e
usa a permissão já definida para cada tipo antes de consultar as linhas. Erros
de tipo/filtro, sessão e permissão são, respectivamente, HTTP 400, 401 e 403
com JSON. A resposta de sucesso é HTML com as linhas renderizadas pelos mesmos
partials da página inicial, acompanhada por `X-Resultado-Total`,
`X-Resultado-Mostrado` e `X-Resultado-Tem-Mais`.

Os relatórios operacionais devolvem no máximo 50 linhas por resposta. A
auditoria devolve até 500 linhas, para manter visíveis os eventos mais antigos
do período em bases com actividade elevada; em ambos os casos o contador
informa o total encontrado. A consulta continua ordenada do mais recente para
o mais antigo.

## Planos EXPLAIN observados

Executados localmente com consultas `EXPLAIN SELECT` e a conta de teste:

| Consulta | Plano observado |
| --- | --- |
| Sem vacina | `atendimentos` usa `idx_estado_criado` (36 linhas estimadas); associações e entidades relacionadas usam índices/PK |
| Vacinações | varrimento de 107 vacinações (`ALL`), com vacina e criança por PK; `filesort` |
| Stock | a vista agrega 145 lotes estimados; movimentos usam `idx_lote_data`; ordenação temporária |
| Auditoria | varrimento de 3.690 eventos (`ALL`) e `filesort`; utilizador por PK |
| Contactos de faltosos | varrimento de 108 contactos (`ALL`) e `filesort`; utilizador por PK |

Não foi criada migração: estes planos não demonstram uma melhoria de índice
segura para os filtros combinados, e os volumes observados não justificam uma
alteração destrutiva ou uma indexação adicional sem medição de latência.
