# Tuffer — navegação pública e login no checkout

## Experiência pública
- Visitantes podem navegar por produtos, categorias, lojas e carrinho sem autenticação automática.
- Ao iniciar um checkout com itens no carrinho, visitantes sem sessão são enviados para `/entrar?redirect=%2Fcheckout`.
- Login, cadastro e Google preservam o caminho de retorno; o carrinho de visitante é associado à conta pelo serviço de carrinho existente.
- Ações privadas, como favoritos, pedidos e dados pessoais, continuam protegidas.

## Configuração Google OAuth 2.0
1. No Google Cloud Console, crie ou selecione um projeto e configure a tela de consentimento OAuth (nome da aplicação, usuários de teste enquanto estiver em modo de testes).
2. Em Credenciais, crie um **OAuth client ID de aplicação Web**.
3. Adicione a origem JavaScript autorizada `https://tuffer.com.br` se solicitada pela configuração.
4. Adicione exatamente `https://tuffer.com.br/auth/google/callback` como **URI de redirecionamento autorizado** (esquema e domínio precisam coincidir com o `APP_URL` público).
5. No arquivo privado `.env` do servidor, configure:
   ```dotenv
   GOOGLE_CLIENT_ID=seu_client_id
   GOOGLE_CLIENT_SECRET=seu_client_secret
   ```
6. O sistema usa o fluxo Authorization Code OAuth no servidor, com `state` de uso único, validação do e-mail verificado do Google e vínculo do usuário com `social_identities`. A migração 020 já fornece a tabela.
7. Em homologação, teste o cadastro Google de um cliente novo, login Google em cliente existente e retorno seguro para a página original. Não cole o Client Secret em mensagens ou repositório.

