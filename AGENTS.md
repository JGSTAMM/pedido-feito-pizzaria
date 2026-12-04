# Regras do Projeto — Pedido Feito 2.0

## Verificação Obrigatória de Branches e Worktrees Antes de Qualquer Deploy
- **NUNCA fazer deploy antes de analisar todas as branches e worktrees**: Este repositório frequentemente possui múltiplas worktrees e conversas paralelas (`main`, `deploy_projeto_nuvem`, `clone_rea_landing_page`, feature branches). Antes de iniciar qualquer build final ou deploy para a VPS (`pedidofeito.tech`), é obrigatório conferir se a branch atual não vai sobrescrever ou reverter código de outra branch.
- **Checklist Obrigatório Pré-Deploy**:
  1. Executar `git worktree list`, `git branch -vv` e `git log --all --oneline -n 15 --graph`.
  2. Verificar se há commits não mesclados em outras branches (`git branch --no-merged HEAD`) e checar `git -C <worktree> status --short` nas worktrees ativas.
  3. Conferir na VPS (`ssh root@189.24.3.4`) se o build/código atualmente publicado pertence a outra branch mais recente antes de extrair arquivos.
  4. **Proibido sobrescrever trabalho de outra branch**: havendo commits de outra branch que devem permanecer em produção, fazer `git merge` antes do deploy (ou confirmar explicitamente com o usuário), validar testes/build pós-merge e só então publicar.
  5. Após publicar com sucesso, alinhar via `--ff-only` as worktrees irmãs que estiverem limpas para evitar que outra conversa reverta o ambiente no próximo deploy.
