# Tech Finder — primeira versão (28/12/2026)

- `comparativos/index.html`: categoria e assistente conectado à API pública existente (fallback JSON).
- `poco-x7-pro-vs-poco-x8-pro/index.html`: artigo piloto, regras de decisão contextual e referências de preço de 25/12.
- `tech-finder/advisor.*` e imagens: componente isolado; não modifica PHP ou MySQL.
- `index.html`, `sitemap.xml`: exemplo de patch sobre a branch de filtro por loja de 26/12, não são cópias da produção atual.
- `docs/tech-finder-v2/patch_portal.py`: aplicar somente em cópia da versão atual de produção, com backup, verificar diff e testar. Não substituir todo o portal pela branch.
- A pesquisa existente preserva IDs e scripts; permanece dentro de uma seção expansível.
- As recomendações de outros modelos respeitam dados registrados; não inferem desempenho nem compatibilidade. No piloto, os preços são referências do editor, não consultas ao vivo (as variantes não foram validadas no catálogo).
- Eventos dataLayer de início, envio e conclusão do assistente são opcionais; não enviam orçamento nem modelo digitado. Configuração GA4/GTM e validação são pendentes.
- Perfil persistente, histórico, radar e alertas: próximos passos.
- Validação: sintaxe JS e verificação XML realizadas; teste Playwright preparado, mas Chromium local não estava instalado corretamente (não executado). Deve ser rodado antes do deploy.
