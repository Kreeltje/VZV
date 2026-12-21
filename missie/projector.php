<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Woordwolk Sessie</title>
</head>
<body>
    <h1>Woordwolk</h1>
    <h2>Sessiecode: <span id="session-code"></span></h2>
    <div id="word-cloud" style="width: 100%; height: 500px;"></div>

    <script>
        // Nieuwe sessie starten
        fetch("api/start_session.php")
            .then(response => response.json())
            .then(data => {
                if (data.session_code) {
                    document.getElementById("session-code").innerText = data.session_code;
                    loadWordCloud(data.session_code);
                } else {
                    alert("Fout bij het starten van de sessie.");
                }
            });

        function loadWordCloud(sessionCode) {
            setInterval(() => {
                $.get(`api/get_word_cloud.php?session_code=${sessionCode}`, function (data) {
                    $("#word-cloud").html(data.html);
                }, "json");
            }, 2000);
        }
    </script>
</body>
</html>
