<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Woord Invoeren</title>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body>
    <h1>Doe mee aan de Woordwolk!</h1>
    <form id="word-form">
        <label for="session-code">Sessiecode:</label>
        <input type="text" id="session-code" name="session_code" placeholder="Voer sessiecode in" required>
        <br><br>

        <label for="connection">Wat is jouw verbondenheid met de club?</label>
        <select id="connection" name="connection" required>
            <option value="" disabled selected>Kies...</option>
            <option value="lid">Lid</option>
            <option value="vrijwilliger">Vrijwilliger</option>
            <option value="ouder/verzorger">Ouder/Verzorger</option>
            <option value="supporter">Supporter</option>
        </select>
        <br><br>

        <label for="words">Jouw woorden (gescheiden door komma's):</label>
        <input type="text" id="words" name="words" placeholder="Bijvoorbeeld: passie, energie, teamwork" required>
        <br><br>

        <button type="submit">Verstuur</button>
    </form>
    <div id="response"></div>

    <script>
        $("#word-form").on("submit", function (e) {
            e.preventDefault();
            $.post("api/submit_words.php", $(this).serialize(), function (data) {
                $("#response").html(data.message);
            }, "json");
        });
    </script>
</body>
</html>
