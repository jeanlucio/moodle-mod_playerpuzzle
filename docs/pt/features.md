# ✨ Funcionalidades

## ⚔️ Jogabilidade

* **Combate Match-3 por turnos:** um tabuleiro 8×8 onde o estudante troca peças para
  atacar um oponente. Sete tipos de peça, cada uma com seu efeito — veja
  [Como o Combate Funciona](#combat).
* **Oponente simétrico:** toda peça resolve exatamente do mesmo jeito no turno do oponente e no do
  estudante — o oponente causa dano, acumula multiplicador de crítico, enfeitiça, se protege, se cura e
  acumula a própria moeda.
* **Desafios de pergunta:** encher a barra do Orbe de Mana abre uma pergunta; acertar é um ataque
  crítico, errar zera o multiplicador de Estrelas. Veja [Motor de Questões](#questions).
* **Heróis:** na Campanha o estudante escolhe um de seis heróis, cada um especialista em HP, ataque ou
  armadura, e o faz crescer com melhorias compradas na loja, em quatro estágios. Veja [Heróis](#herois).
* **Onze oponentes com poderes:** a Campanha enfrenta dez oponentes, um por fase de cada nível, cada um com um
  poder próprio (regenerar, um Escudo armado, um feitiço mais forte...), e um chefão final que responde à
  especialidade do herói do estudante. Veja [Oponentes](#opponents).
* **Dois modos de jogo:** **Campanha** (até 10 níveis × 10 fases, onde vencer nunca gasta uma
  tentativa) e **Partida Única** (uma rodada autocontida e repetível). Veja
  [Modos de Jogo](#game-modes).
* **Três dificuldades,** escolhidas pelo estudante, que nunca mudam a nota: Fácil, Normal e Difícil
  escalam o oponente, a recompensa em moedas e a frequência com que o oponente acerta a pergunta, e o Difícil
  também dá ao estudante mais HP para as lutas mais longas.
* **Pergunta inicial:** toda fase começa com uma pergunta que decide quem joga primeiro; acertou, o
  estudante, senão o oponente. Ela conta como uma pergunta respondida.
* **Mínimo de questões por partida:** o oponente fica com 1 HP se cair antes de o estudante
  ter respondido o número exigido de perguntas, e cada combo de Orbe faz a próxima.
* **Retome de onde parou:** o tabuleiro e a luta são salvos durante o jogo, então fechar a aba ou
  recarregar a página retoma a luta de onde estava. O botão de bandeira também oferece sair e continuar
  depois, sem custo, ou desistir da partida. A próxima fase, ou uma nova tentativa depois de uma derrota, começa na
  mesma página, então um jogo em tela cheia continua em tela cheia.
* **Partida Demo:** uma luta de prática guiada (100 de HP dos dois lados), sempre disponível no Lobby,
  que nunca conta para nota, moedas ou tentativas. Um balão explica cada peça na primeira vez em que o
  estudante a combina, e a tela final lista as peças que não apareceram.
* **Revisão após a partida:** cada pergunta respondida, com a resposta do estudante e a correta.

## 🏛️ Lobby e economia

* **Lobby como tela inicial:** progresso, o histórico da Campanha, dificuldade, a contagem de tentativas, o
  aviso de mínimo de questões e **Jogar**, com botões para as **Configurações**, o **Ranking**, a **Demo**, o
  **Como jogar**, a **Loja** e a desistência da Campanha.
* **Como jogar:** uma ajuda que o estudante abre no Lobby e, pelo botão **?**, durante a luta: o objetivo, as
  sete peças, as perguntas, a dificuldade, a loja, o modo de jogo, como mexer nas peças (mouse, toque ou
  teclado) e o que cada botão do jogo faz. O que a atividade não tem (as perguntas de um banco vazio, o texto
  da Campanha numa Partida Única, a loja para um visitante) fica de fora.
* **PuzzleCoin:** a moeda persistente do próprio plugin, ganha ao vencer fases e partidas.
* **Loja de loadout:** antes da partida, o estudante gasta PuzzleCoin em consumíveis — Poção,
  Escudo, Magia Rápida, Espada e Dica da Questão — e os usa durante a luta, dentro de um limite
  fixo por fase. Veja [Combate](#combat).
* **Vínculo opcional com o PlayerHUD:** com o [block_playerhud](#playerhud) no curso, os
  estudantes podem transferir moedas do PlayerHUD para PuzzleCoin, uma nova tentativa pode custar
  um item do PlayerHUD, e uma vitória pode conceder um. Sem ele, tudo isso acima continua
  funcionando.
* **Ranking da turma:** um placar opcional, independente da nota, que respeita grupos separados. Mostra os 5
  primeiros e a linha do próprio estudante. Um estudante aparece como "Estudante anônimo" para os colegas até o
  Lobby avisá-lo, uma vez, de que os colegas veem o seu nome e os seus pontos; ele pode ficar anônimo ali mesmo ou
  depois nas configurações do Lobby. Os pontos somam tudo o que foi jogado, contando só vitórias que o servidor
  verificou: na Campanha cada Campanha vale até 100 pontos pelo quanto avançou (vezes a taxa de acerto quando os
  erros contam), incluindo a que está em andamento; na Partida Única cada partida vencida vale até 100.

## 📚 Questões

* **Três fontes por atividade:** importar do Banco de Questões do Moodle, escrever à mão ou gerar
  com IA. Múltipla escolha e Verdadeiro/Falso.
* **Revisão do professor:** as questões geradas por IA aparecem primeiro numa prévia e são salvas
  como pendentes; nenhuma é sorteada numa partida antes de ser aprovada. Aprovar e excluir em lote.
* **Por nível e por fase:** na Campanha, cada questão pode servir a um nível, a uma fase ou aos dois;
  a geração por IA já salva o lote com o nível, a fase e o tipo escolhidos.
* **Dicas:** uma dica opcional por questão, usada pelo consumível Dica.

## 📊 Notas e ferramentas do professor

* **Livro de notas:** um item de nota de verdade, escalado pela Nota Máxima configurada (pontos, ou
  sem nota), com nota para aprovação e uma variante opcional "considerar erros". Veja
  [Modos de Jogo](#game-modes).
* **Conclusão personalizada:** exija um número de tentativas e/ou vitórias.
* **Limites e ritmo:** tentativas por Campanha, quantas Campanhas ou partidas um estudante pode jogar e um
  cooldown opcional entre partidas ou entre Campanhas. O Lobby diz antes o que o próximo Jogar exige (a
  tentativa em que está, o custo de nova tentativa, quando o cooldown termina), e um início que as regras
  recusam é explicado numa caixa de diálogo, e não numa página de erro. Uma Campanha em andamento pode ser
  abandonada pelo Lobby.
* **Relatório do professor:** progresso por estudante, dano médio ao oponente e taxa de acerto, as
  questões mais erradas, a distribuição das notas (que some, com a coluna de nota, numa atividade sem nota), a
  taxa de conclusão e, na Campanha, como foi cada
  dificuldade (fases vencidas de primeira, por dificuldade e por fase do nível) e quais heróis os estudantes escolheram (a Partida Única mostra as partidas vencidas por dificuldade), respeitando grupos
  separados. A tabela de estudantes é paginada, 50 por vez, então uma turma de milhares abre tão
  rápido quanto uma pequena.
* **Backup e restauração,** com o banco de questões e, quando os dados de usuário são incluídos, com as
  tentativas, os heróis, o estoque do loadout e os registros de questões. Duplicar a atividade copia as
  configurações e o banco de questões, sem dados de nenhum estudante.

## 🛡️ Integridade

* **JSON Cego:** a resposta correta nunca chega ao navegador antes de o servidor julgá-la.
* **Reprodução no servidor:** o servidor refaz as jogadas registradas pelo estudante a partir de
  uma semente que ele mesmo emitiu e calcula o resultado real, em vez de confiar no que o cliente
  reporta.
* **Tokens de uso único e travas atômicas** contra requisições repetidas ou paralelas.

Veja [Segurança e Anti-Trapaça](#security).

## ♿ Acessibilidade

O tabuleiro é uma grade de verdade sobre as peças (navegação por setas, Enter para selecionar uma peça e
trocá-la com a vizinha, jogadas por teclas numéricas e anúncios `aria-live` a cada turno), com botões reais
e rotulados, um `<dialog>` nativo para as perguntas e uma narração falada opcional. Veja
[Acessibilidade](#accessibility).

## 🔐 Privacidade e qualidade

* **Provedor de privacidade:** metadados, exportação e exclusão de toda tabela que guarda dado
  pessoal, mais as preferências de som e de narração.
* **Testes automatizados:** PHPUnit, testes unitários de JavaScript sem navegador e Behat, verdes
  em toda a matriz de CI (Moodle 4.5 → 5.3). Veja [Testes Automatizados](#testing).

## ⏳ Fora desta versão

* 🥊 **Modo Disputa (V2):** um modo frente a frente num tabuleiro compartilhado. Depende de um
  transporte em tempo real que ainda não está disponível, então está desenhado, mas não
  construído.
* ⏱️ **Tempo limite por partida:** removido do formulário porque nada o aplicava. Se voltar, será
  desenhado para ser conferido no servidor.
* 💲 **Preços da loja espelhando uma troca do PlayerHUD:** os preços são fixos hoje (veja
  [Combate](#combat)); seguir uma troca configurada no PlayerHUD é um passo futuro possível.

<p class="page-hint">Tudo o que está listado acima funciona hoje e é coberto pela suíte de testes automatizados.</p>
