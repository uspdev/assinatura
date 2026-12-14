<script>
    // reenvio de e-mail sem sair da página
    document.querySelectorAll('.reenviar-email').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            fetch(link.href).then(function (r) { return r.text(); }).then(alert)
                .catch(function () { alert('Erro ao reenviar o e-mail.'); });
        });
    });
</script>
