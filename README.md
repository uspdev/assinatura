# uspdev/assinatura

Assinatura eletrônica de documentos PDF em aplicações Laravel da USP.

- Assinantes **USP** (com nº USP) assinam logados com a Senha Única.
- **O último assinante precisa ser sempre uma pessoa com nº USP** (veja [Regra do último assinante](#regra-do-último-assinante)).
- Assinantes **externos** (sem nº USP) recebem por e-mail um link temporário e um código de validação.
- A assinatura só é **concluída quando o último assinante assina**. Nessa hora é gerado o PDF assinado (rodapé de verificação em todas as páginas e uma página final que lista as assinaturas), que é **sempre registrado no ValidaDoc** da USP. Antes disso o documento não aparece como assinado.
- Páginas públicas permitem consultar um documento pelo código impresso nele e validar um PDF enviado.

Requer Laravel 10, 11 ou 12 e PHP 8.1 ou superior.

## Instalação

    composer require uspdev/assinatura
    php artisan migrate

A biblioteca cria as tabelas `assinatura_arquivos` e `assinatura_assinaturas`.

O service provider é registrado automaticamente pelo package discovery. As rotas, views e migrations são carregadas por ele.

## O que configurar na aplicação

Todas as opções têm um padrão e podem ser alteradas no `.env`. Para ver ou alterar o arquivo de configuração:

    php artisan vendor:publish --tag=assinatura-config     # config/assinatura.php

### 1. Pasta onde ficam os documentos

```env
ASSINATURA_DISCO=local          # disco de config/filesystems.php (precisa ser local)
ASSINATURA_PASTA=assinaturas    # pasta dentro do disco
```

Com o disco `local` padrão do Laravel 11+, os arquivos ficam em:

- `storage/app/private/assinaturas/originais/`: PDFs enviados para assinatura;
- `storage/app/private/assinaturas/assinados/`: o PDF assinado, gerado na última assinatura.

Esses arquivos não ficam públicos. O download é feito por link temporário assinado. Inclua essa pasta no backup.

### 2. ValidaDoc da USP

Peça usuário e senha do ValidaDoc para a sua unidade à STI/USP:

```env
ASSINATURA_VALIDADOC_USERNAME=usuario
ASSINATURA_VALIDADOC_PASSWORD=senha
ASSINATURA_NOME_SISTEMA="Nome do seu sistema"   # enviado ao ValidaDoc e usado no assunto do e-mail
```

O PDF assinado traz, na página de assinaturas, o link de validação do ValidaDoc com o código do registro (`https://portalservicos.usp.br/iddigital/<código>`). Como o código só existe depois do registro, na última assinatura o PDF é gerado duas vezes: a versão enviada ao ValidaDoc (`path_arquivo_validado` em `assinatura_arquivos`) e a final, igual mais o link (`path_arquivo_assinado`), que é a entregue a todos.

O registro no ValidaDoc é obrigatório: sem usuário e senha a última assinatura falha. `ASSINATURA_VALIDADOC_HABILITADO=false` desliga o ValidaDoc e serve só para testes automatizados (no `phpunit.xml`).

Regras do ValidaDoc:

- O documento é registrado em nome do **último assinante**, que por isso precisa ser uma pessoa com nº USP, logada com a Senha Única (veja [Regra do último assinante](#regra-do-último-assinante)).
- O registro usa o `wsuserid` da Senha Única da pessoa logada, enviado como `Authorization: Bearer`. A [uspdev/senhaunica-socialite](https://github.com/uspdev/senhaunica-socialite) **4.5.15 ou superior** grava esse valor na sessão (`oauth_wsuserid`) no login. Use essa versão ou mais nova (`composer require uspdev/senhaunica-socialite:^4.5.15`). Em outro tipo de login, coloque o token na sessão, na chave `oauth_wsuserid`, ou informe de onde lê-lo:

  ```php
  // AppServiceProvider::boot()
  \Uspdev\Assinatura\Service\ValidaDoc::tokenUsando(fn () => session('meu_wsuserid'));
  ```

- A última assinatura e o registro no ValidaDoc são uma coisa só: se o registro falhar (serviço fora do ar, credencial errada, sessão sem `wsuserid`), a última assinatura é desfeita, o PDF gerado é apagado, o erro vai para o log e a pessoa vê a mensagem e pode assinar de novo. Assim, nenhum documento fica "assinado" sem estar no ValidaDoc.

### 3. E-mail

Quando um assinante é cadastrado, ele recebe um e-mail. Configure o envio de e-mail (`MAIL_*`) e a fila (`QUEUE_CONNECTION`) da aplicação: o e-mail usa `Mail::queue()`.

```env
ASSINATURA_ENVIAR_EMAIL=true        # false para não enviar
ASSINATURA_VALIDADE_LINK_DIAS=30    # validade do link enviado aos externos
```

Confira se o `APP_URL` está correto: ele é usado nos links do e-mail e no PDF assinado.

### 4. Layout das páginas

As páginas da biblioteca usam `@extends(config('assinatura.layout'))` e `@section('content')`. O padrão é `laravel-usp-theme::master`. Para usar o layout da aplicação:

```env
ASSINATURA_LAYOUT=main
```

Para personalizar as views: `php artisan vendor:publish --tag=assinatura-views`.

### 5. Login

As rotas de quem está logado usam o middleware `auth`, e o model `User` precisa ter os atributos `codpes` e `email`. A senhaunica-socialite atende os dois requisitos.

O gate de administração, que acessa todos os documentos, cadastra pela rota `/assinatura/cadastro` e lista tudo em `/assinatura/listar-docs-assinados`, é configurado assim:

```env
ASSINATURA_GATE_ADMIN=admin   # nome do Gate; vazio = ninguém
```

## Uso

### Enviar um PDF para assinatura

```php
use Uspdev\Assinatura\Service\Assinatura;

$idArquivo = Assinatura::create(
    $request->file('pdf'),       // UploadedFile ou caminho absoluto de um PDF
    [
        // externo: assina primeiro, pelo link enviado por e-mail
        ['nome' => 'Fulana', 'email' => 'fulana@example.com', 'ordem_assinatura' => 1],
        // USP: assina por último (necessário para o ValidaDoc)
        ['nome' => 'Ciclano', 'email' => 'ciclano@usp.br', 'codpes' => 1234567, 'ordem_assinatura' => 2],
    ],
    'contrato.pdf'                // opcional: nome mostrado aos assinantes
);
```

A biblioteca copia o PDF para a pasta configurada e grava o checksum (SHA-256). Cada assinante recebe um e-mail. Só os externos (sem nº USP) recebem um código de validação próprio, que usam para assinar; quem é da USP assina logado com a Senha Única e não tem código (`codigo_validacao` fica nulo em `assinatura_assinaturas`).

Assinantes com a mesma `ordem_assinatura` podem assinar em qualquer ordem. Um assinante só assina depois de todos os que têm ordem menor.

Pode haver quantos assinantes forem necessários, USP ou externos, em qualquer ordem, desde que a regra abaixo seja respeitada.

### Regra do último assinante

> **O último assinante tem que ser uma pessoa com nº USP.**

O último assinante é quem tem a maior `ordem_assinatura`. Ele precisa ter `codpes` (nº USP) e assina logado com a Senha Única. Se houver mais de um assinante com a maior ordem, **todos** eles precisam ter `codpes`.

O motivo é o registro no ValidaDoc: ele é feito quando a última assinatura acontece, em nome de quem assinou por último, com o token da Senha Única dessa pessoa. Um assinante externo não tem nº USP nem Senha Única.

`Assinatura::create()` recusa a lista, com `AssinaturaException`, quando a regra não é respeitada. Isso vale também com o ValidaDoc desligado.

```php
// válido: externo primeiro, USP por último
[['nome' => 'Fulana', 'email' => 'fulana@example.com', 'ordem_assinatura' => 1],
 ['nome' => 'Ciclano', 'email' => 'ciclano@usp.br', 'codpes' => 1234567, 'ordem_assinatura' => 2]]

// inválido: o último (ordem 2) não tem nº USP
[['nome' => 'Ciclano', 'email' => 'ciclano@usp.br', 'codpes' => 1234567, 'ordem_assinatura' => 1],
 ['nome' => 'Fulana', 'email' => 'fulana@example.com', 'ordem_assinatura' => 2]]
```

Nos formulários da aplicação, deixe isso claro para quem monta a lista. Por exemplo: coloque a pessoa logada como último assinante e marque o nº USP do último como obrigatório.

### Como cada pessoa assina

| Assinante | Onde assina |
|---|---|
| USP (`codpes`) | `/assinatura/pendentes`, logado com o mesmo nº USP. Pode assinar vários documentos de uma vez. |
| Externo | Link temporário recebido por e-mail (`/assinatura/assinar/{id}?signature=...`), com o código do e-mail. |

A assinatura também pode ser feita pela aplicação:

```php
Assinatura::assinar($assinaturaModel);            // USP: usa o usuário logado
Assinatura::assinar($assinaturaModel, $codigo);   // externo

// pelo id do arquivo e e-mail do assinante; retorna a mensagem de sucesso ou de erro (não lança exceção)
Assinatura::geraAssinatura($idArquivo, $email, $codigo = null);
```

Em caso de erro, os dois lançam `Uspdev\Assinatura\Exceptions\AssinaturaException`, com uma mensagem que pode ser mostrada ao usuário.

### Obter o documento assinado

```php
use Uspdev\Assinatura\Models\Arquivo;

Assinatura::verificaAssinaturas($idArquivo);   // true se a assinatura foi concluída (o último assinou)
Assinatura::ultimoDocumento($idArquivo);       // caminho, no disco, do PDF assinado (ou do original, se não concluído)
Assinatura::obterArquivoAssinado($idArquivo);  // resposta de download do PDF assinado; 404 se não concluído
Assinatura::obterUrlArquivoAssinado($idArquivo); // link temporário (60 min) do PDF assinado; null se não concluído

$arquivo = Arquivo::with('assinaturas')->find($idArquivo);
$arquivo->assinado;            // bool: assinatura concluída
$arquivo->urlDownload();       // link temporário (60 min): o PDF assinado, se concluído, ou o original
$arquivo->codigo_validacao;    // código impresso no PDF, para a consulta pública
$arquivo->codigo_validacao_usp;// código do ValidaDoc

Assinatura::reenvioEmail($idArquivo, $email);  // reenvia o e-mail a um assinante
Assinatura::enviarLinksPendentes($email);      // reenvia os links de tudo o que o e-mail tem para assinar
```

Exemplo em uma view, mostrando o documento e a situação:

```blade
@php use Uspdev\Assinatura\Service\Assinatura; @endphp

@if ($url = Assinatura::obterUrlArquivoAssinado($idArquivo))
    <a href="{{ $url }}" target="_blank">Documento assinado</a>
    <a href="{{ route('assinatura.validar') }}">Validar documento</a>
@else
    AGUARDANDO ASSINATURA
@endif
```

### Rotas oferecidas pela biblioteca

São 18 rotas. Todas ficam no prefixo `/assinatura` (`prefixo_rotas` no config), usam o middleware `web` e têm nomes começando com `assinatura.`.

**Acesso aos arquivos**: ver a última coluna.
- *assinante*: pessoa logada que é assinante do documento (pelo nº USP ou pelo e-mail);
- *admin*: pessoa logada que passa no gate `config('assinatura.gate_admin')` (padrão `admin`, variável `ASSINATURA_GATE_ADMIN`);
- *link assinado*: URL gerada com `URL::temporarySignedRoute()`, como a de `$arquivo->urlDownload()`.

#### Documentos

| Método e rota | Nome | O que faz | Acesso |
|---|---|---|---|
| `GET /assinatura/arquivo/{arquivo}` | `assinatura.arquivo.original` | Baixa o PDF original, antes das assinaturas | assinante, admin ou link assinado |
| `GET /assinatura/view/{arquivo}` | `assinatura.view` | Mostra no navegador o PDF assinado, se concluído, ou o original | assinante, admin ou link assinado |
| `GET /assinatura/doc_assinado/{idArquivo}` | `assinatura.arquivo.assinado` | Baixa o documento final; 404 enquanto falta alguém assinar | assinante, admin ou link assinado |
| `GET /assinatura/url/{idArquivo}` | `assinatura.url.assinado` | JSON com `assinado`, `url` (link de 60 min do PDF assinado, se concluído, ou do original), `url_assinado` (link do PDF assinado; null se não concluído), `codigo_validacao` e `codigo_validacao_usp` | assinante, admin ou link assinado |
| `POST /assinatura/cadastro` | `assinatura.cadastro` | Envia um PDF para assinatura. Campos: `arquivo` e `assinantes[i][nome\|email\|codpes\|ordem_assinatura]`. Sem `ordem_assinatura`, vale a posição na lista. Responde com redirect ou, se `Accept: application/json`, com `{"arquivo_id": ...}` | admin |

#### Assinar

| Método e rota | Nome | O que faz | Acesso |
|---|---|---|---|
| `GET /assinatura/pendentes` | `assinatura.pendentes` | Documentos que a pessoa logada (nº USP) tem para assinar e os que já assinou | logado |
| `POST /assinatura/pendentes` | `assinatura.assinar.pendentes` | Assina os selecionados (`assinaturas[]` = ids de assinatura) | logado |
| `POST /assinatura/geraAssinatura` | `assinatura.geraassinaturas` | Assina como a pessoa logada (`arq_assinatura[]` = ids de **arquivo**). Assinante sem nº USP envia o código em `codigo_validacao{id}` ou nas 4 partes `codigo_validacao1{id}` a `codigo_validacao4{id}` | logado |
| `GET /assinatura/assinar/{assinatura}` | `assinatura.externo` | Página do assinante externo: mostra o documento e pede o código | link assinado (enviado por e-mail) |
| `POST /assinatura/assinar/{assinatura}` | `assinatura.assinar.externo` | Assina com o código (`codigo`) | link assinado |

#### Administração

| Método e rota | Nome | O que faz | Acesso |
|---|---|---|---|
| `GET /assinatura/documentos` | `assinatura.documentos` | Administração: todos os documentos enviados para assinatura, com assinantes, `1/3 assinaram`, situação, código do ValidaDoc, ações (ver, original, baixar assinado, URL JSON, reenviar e-mail aos pendentes), busca por `?busca=` (nome do arquivo, código, assinante ou e-mail) e um formulário para enviar um PDF para assinatura | admin |
| `GET /assinatura/documentos/{arquivo}` | `assinatura.documentos.show` | Administração: status de um documento, com barra de progresso e cada assinante na ordem: *assinou* (data e hora), *pode assinar agora* ou *aguardando os anteriores*; reenvio de e-mail aos pendentes | admin |

#### Listar, reenviar e verificar

| Método e rota | Nome | O que faz | Acesso |
|---|---|---|---|
| `GET /assinatura/listar-docs-assinados` | `assinatura.arquivo.ass.email` | Lista os documentos assinados, com assinantes, situação, código e links. Cada pessoa vê os documentos em que ela assinou; o admin vê todos e pode filtrar por `?email=` | logado |
| `GET /assinatura/pendente/{email?}` | `assinatura.pendente` | Logado: redireciona para `/assinatura/pendentes`. Sem login: reenvia ao e-mail informado os links de tudo o que ele tem para assinar, sem revelar se há algum | público (10/min) |
| `GET /assinatura/reenviarEmail/{arquivo}/{email}` | `assinatura.reenviar.email` | Reenvia o e-mail de assinatura a um assinante pendente. Responde com um texto; o e-mail só vai para o endereço cadastrado | público (5/min) |
| `GET /assinatura/consulta?codigo=...` | `assinatura.consulta` | Consulta pelo código impresso no PDF: destaque verde "Documento válido e assinado" com o link de verificação no ValidaDoc (`https://portalservicos.usp.br/iddigital/<código>`) quando concluído (ou quantos já assinaram), assinantes e download do PDF assinado | público |
| `GET /assinatura/validar` | `assinatura.validar` | Formulário para validar um PDF | público |
| `POST /assinatura/validar` | `assinatura.validar.enviar` | Compara o PDF enviado (SHA-256) com os PDFs assinados e consulta o ValidaDoc | público (10/min) |

Exemplos de uso na aplicação:

```blade
<a href="{{ route('assinatura.pendentes') }}">Para assinar</a>
<a href="{{ route('assinatura.arquivo.ass.email') }}">Documentos assinados</a>
<a href="{{ route('assinatura.view', $arquivo) }}">Ver</a>
<a href="{{ route('assinatura.arquivo.assinado', $arquivo->id) }}">Baixar assinado</a>
<a href="{{ route('assinatura.consulta', ['codigo' => $arquivo->codigo_validacao]) }}">Consultar</a>
```

## Limitações

- O PDF é processado com o FPDI gratuito, que não lê PDFs criptografados nem PDFs com compressão de objetos (PDF 1.5+ com *object streams*). Nesses casos, `create()`/`assinar()` lançam `AssinaturaException`, com a orientação de salvar o arquivo como PDF 1.4. PDFs gerados pelo dompdf funcionam.
