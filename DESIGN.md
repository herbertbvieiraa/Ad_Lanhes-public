# Sistema de design

## Paleta
- `--ink`: texto principal e superfícies escuras
- `--black`: navegação e fundo
- `--paper`: fundo neutro
- `--white`: superfícies claras
- `--yellow`: destaque e chamada visual
- `--red`: ação principal e preço
- `--muted`: texto secundário
- `--line`: divisões e contornos

## Tipografia
- Títulos: Barlow Condensed
- Texto e controles: DM Sans
- A hierarchy must have clear size and weight steps. Avoid extra display weights or unearned italics.

## Layout
- Container público máximo de 1190 px; painel administrativo pode chegar a 1320 px para acomodar a fila operacional
- Grid com tracks flexíveis no formato `minmax(0, 1fr)`
- Espaçamento baseado em uma escala curta de 4, 8, 12, 16, 24, 32 e 48 px
- Cards de produto agrupam imagem, nome, descrição e ação
- Fotografia real dos produtos em primeiro plano; textos em caixa natural e informações práticas em destaque
- O painel organiza a rotina por seções claras, com cabeçalho escuro e navegação acessível também em telas pequenas
- As telas de acesso da equipe, entregadores e clientes mantêm os mesmos nomes, tipografia e cores da loja
- O rodapé institucional é compartilhado entre o cardápio, as áreas de acesso e o painel, com links úteis e horário em uma composição responsiva

## Superfícies
- Bordas retas ou raios pequenos
- Sombras suaves apenas quando comunicam profundidade ou elevação
- Sem gradientes decorativos
- No hero, manter anéis geométricos discretos; reservar os ícones de lanches e bebidas para o fundo do cardápio
- Sem cards dentro de cards

## Interação
- Feedback imediato ao adicionar itens
- Estados visíveis para hover, foco, ativo e desabilitado
- Foco via contorno amarelo aparente
- Animações rápidas, reversíveis e independentes da permanência do usuário na seção
- Redução completa do movimento sob `prefers-reduced-motion`
