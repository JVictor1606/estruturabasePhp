// Evita envio duplicado: depois que um formulário é enviado, os botões de envio ficam desabilitados.
// Um duplo clique (ou Enter repetido) cria dois registros, porque o servidor não distingue os dois POSTs.
//
// Regras:
//  - Se algo cancelou o envio (validação do navegador ou do layout), os botões continuam liberados.
//  - Se o servidor devolver erro, a página é recarregada e o formulário nasce com os botões liberados.
//  - Voltar pelo navegador (bfcache) restaura a página como estava: aqui liberamos de novo.
//  - Só mexemos nos botões que nós mesmos desabilitamos (data-envio-bloqueado); um botão que a tela
//    deixa desabilitado de propósito (ex.: "Verificar código" até digitar 6 dígitos) não é tocado.
(function () {
    var MARCA = 'data-envio-bloqueado';

    function botoesDeEnvio(form) {
        return form.querySelectorAll('button[type="submit"], input[type="submit"]');
    }

    function bloquear(form) {
        botoesDeEnvio(form).forEach(function (botao) {
            if (botao.disabled) return;
            botao.disabled = true;
            botao.setAttribute(MARCA, 'true');
        });
    }

    function liberarTudo() {
        document.querySelectorAll('[' + MARCA + ']').forEach(function (botao) {
            botao.disabled = false;
            botao.removeAttribute(MARCA);
        });
    }

    // Na fase de bubbling o listener do formulário (validação) já rodou e pode ter cancelado o envio.
    document.addEventListener('submit', function (evento) {
        if (evento.defaultPrevented) return;

        var form = evento.target;
        if (!(form instanceof HTMLFormElement)) return;

        // Adiado de propósito: o navegador monta os dados do formulário depois deste evento,
        // e um botão desabilitado antes disso não envia o seu name/value.
        setTimeout(function () { bloquear(form); }, 0);
    });

    window.addEventListener('pageshow', function (evento) {
        if (evento.persisted) liberarTudo();
    });
})();
