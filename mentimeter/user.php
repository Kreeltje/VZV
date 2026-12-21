<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Deelname Sessies</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <style>
        #questionDisplay {
            margin-top: 20px;
        }
        #answerContainer {
            display: none;
            margin-top: 20px;
        }
        #userAnswer[readonly] {
            background-color: #f0f0f0;
        }
    </style>
</head>
<body class="container mt-4">

    <div id="roleSelectionContainer" class="text-center">
        <p>Kies een rol en neem deel aan de sessie:</p>
        <select id="role" class="form-select mb-3" required>
            <option value="" disabled selected>-- Maak een keuze --</option>
            <option value="speler">Speler</option>
            <option value="vrijwilliger">Vrijwilliger</option>
            <option value="ouder">Ouder / Verzorger</option>
            <option value="supporter">Supporter</option>
        </select>
		<input type="number" id="age" class="form-control mb-2" placeholder="Voer je leeftijd in" min="0" required>
		<div class="d-grid gap-2">
			<button id="roleSelectButton" class="btn btn-success mt-3">Bevestig Rol</button>
		</div>
    </div>

    <h2 id="questionDisplay" style="display:none;">Een ogenblik, we beginnen zo met de vragen...</h2>

    <!-- Antwoord invoerveld en knop om het antwoord in te dienen -->
    <div id="answerContainer" class="text-center">
        <textarea id="userAnswer" class="form-control mb-3" placeholder="Voer je antwoord in (meerdere antwoorden scheiden met een komma)" rows="3"></textarea>
		<div class="d-grid gap-2">
			<button id="submitAnswerButton" class="btn btn-danger">Bevestig Antwoord</button>

		</div>
    </div>
		<button id="refreshButton" class="btn btn-primary position-fixed bottom-0 mb-3" style="display: none;" onclick="location.reload();">
			<i class="bi bi-arrow-clockwise"></i>
		</button>
    <!-- Gebruik de juiste Firebase CDN-modules voor Firebase 9+ -->
    <script src="https://www.gstatic.com/firebasejs/9.6.10/firebase-app.js" type="module"></script>
    <script src="https://www.gstatic.com/firebasejs/9.6.10/firebase-firestore.js" type="module"></script>

    <script type="module">
    import { initializeApp } from "https://www.gstatic.com/firebasejs/9.6.10/firebase-app.js";
    import { getFirestore, collection, addDoc, query, where, onSnapshot, getDocs, serverTimestamp, doc, getDoc, setDoc, updateDoc } from "https://www.gstatic.com/firebasejs/9.6.10/firebase-firestore.js";

    const firebaseConfig = {
        apiKey: "API_KEY",
        authDomain: "vzv-voetbal.firebaseapp.com",
        projectId: "vzv-voetbal",
        storageBucket: "vzv-voetbal.firebasestorage.app",
        messagingSenderId: "62348028277",
        appId: "1:62348028277:web:3af295947650e1d7becb3c",
        measurementId: "G-J7NHG97ERS"
    };

    const app = initializeApp(firebaseConfig);
    const db = getFirestore(app);
	
	
	document.addEventListener('DOMContentLoaded', function () {
    
    checkRoleStatus();  // Dit controleert of de rol is ingesteld of verlopen en handelt de rolkeuze af

    // Sla het antwoord tijdelijk op
    document.getElementById("userAnswer").addEventListener("input", function () {
        const questionId = document.getElementById("questionDisplay").dataset.questionId;
        saveTempAnswer(questionId, this.value);
    });

    document.getElementById("submitAnswerButton").addEventListener("click", function () {
        const questionId = document.getElementById("questionDisplay").dataset.questionId;
        submitAnswer(questionId);
    });
	
	// Laat de knop "Ververs" zien als userId bestaat
    const userId = localStorage.getItem("userId");
    if (userId) {
        document.getElementById("refreshButton").style.display = "inline-block";
    }
	
});


// Functie om de rolstatus te controleren en de gebruiker opnieuw een rol te laten kiezen als deze ouder is dan 24 uur
async function checkRoleStatus() {
    let userId = localStorage.getItem("userId");
    let userRole = localStorage.getItem("userRole");

    const participantsRef = collection(db, "participants");

    if (!userId || !userRole) {
        // Geen userId of role, nieuwe sessie
        showRoleSelection();
        return;
    }

    const q = query(participantsRef, where("userId", "==", userId));
    const querySnapshot = await getDocs(q);

    if (!querySnapshot.empty) {
        const userDoc = querySnapshot.docs[0];
        const savedTimestamp = userDoc.data().timestamp.toDate();
        const currentTime = new Date();

        // Als ouder dan 24 uur -> nieuwe userId genereren
        if ((currentTime - savedTimestamp) > (24 * 60 * 60 * 1000)) {
            userId = generateUUID();
            localStorage.setItem("userId", userId);

            // timestamp resetten bij nieuwe userId
            localStorage.removeItem("userRole");
            showRoleSelection();
            return;
        } else {
            // rol nog geldig
            
            document.getElementById("roleSelectionContainer").style.display = 'none';
			displayQuestion();
        }
    } else {
        // Gebruiker niet in DB -> nieuwe rol
        showRoleSelection();
    }
}



// Functie om de rol op te slaan in Firestore
async function saveUserRole(userId, userRole) {
    localStorage.setItem("userId", userId);
    localStorage.setItem("userRole", userRole);

    const currentTime = new Date();  // Huidige timestamp voor Firestore

    // Voeg de gebruiker toe of werk de bestaande gebruiker bij
    const participantsRef = collection(db, "participants");
    const q = query(participantsRef, where("userId", "==", userId));
    const querySnapshot = await getDocs(q);

    if (querySnapshot.empty) {
        // Voeg de gebruiker toe als deze nog niet bestaat
        try {
            const docRef = await addDoc(participantsRef, {
                userId: userId,
                role: userRole,
				age: parseInt(document.getElementById("age").value),
                timestamp: currentTime,  // Bewaar de huidige timestamp
            });

            console.log('Nieuwe participant aangemaakt voor user:', userId);
            document.getElementById("roleSelectionContainer").style.display = 'none';
			displayQuestion();
            // Laat de verversknop direct zien
			document.getElementById("refreshButton").style.display = "inline-block";
        } catch (error) {
            console.error("Fout bij opslaan rol:", error);
        }
    } else {
        // Als de gebruiker al bestaat, werk de rol bij zonder de status aan te passen
        querySnapshot.forEach(async (docSnap) => {
            await updateDoc(doc(db, "participants", docSnap.id), {
                role: userRole,
                timestamp: currentTime,  // Werk de timestamp bij
            });

            console.log("User role updated:", userId);
            document.getElementById("roleSelectionContainer").style.display = 'none';
			displayQuestion();
            // Laat de verversknop direct zien
			document.getElementById("refreshButton").style.display = "inline-block";

        });
    }
	
	
}



// Functie die de rolselectie toont en de rol opslaat
async function showRoleSelection() {
    const roleContainer = document.getElementById("roleSelectionContainer");
    roleContainer.style.display = 'block';

    const button = document.getElementById("roleSelectButton");

    // Verwijder eerdere event listeners om dubbele aanroepen te voorkomen
    const newButton = button.cloneNode(true);
    button.parentNode.replaceChild(newButton, button);

    newButton.addEventListener("click", async function () {
        const selectedRole = document.getElementById("role").value;
        const ageValue = document.getElementById("age").value;

        if (!selectedRole) {
            alert("Selecteer een rol.");
            return;
        }

        if (!ageValue || isNaN(ageValue) || parseInt(ageValue) <= 0) {
            alert("Voer een geldige leeftijd in.");
            return;
        }

        let userId = localStorage.getItem("userId");

        if (!userId) {
            userId = generateUUID();
            localStorage.setItem("userId", userId);
            console.log("Generated new User ID:", userId);
        } else {
            console.log("Using existing User ID:", userId);
        }

        await saveUserRole(userId, selectedRole);
        roleContainer.style.display = 'none';
    });
}






	
	function saveTempAnswer(questionId, answer) {
        localStorage.setItem(`tempAnswer_${questionId}`, answer);
    }

    function getTempAnswer(questionId) {
        return localStorage.getItem(`tempAnswer_${questionId}`) || "";
    }

    function generateUUID() {
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
            var r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
            return v.toString(16);
        });
    }

    async function submitAnswer(questionId) {
		const userId = localStorage.getItem("userId");
		const userRole = localStorage.getItem("userRole");
		const userAnswer = document.getElementById("userAnswer").value;

		if (!userId || !questionId) {
			console.error("userId of questionId ontbreekt.");
			alert("Er is een fout opgetreden.");
			return;
		}

		// Vraag ophalen om te zien of splitAnswers aan of uit staat
		const questionRef = doc(db, "questions", questionId);
		const questionSnap = await getDoc(questionRef);
		if (!questionSnap.exists()) {
			console.error("Vraag niet gevonden.");
			return;
		}

		const questionData = questionSnap.data();
		let finalAnswer;

		if (questionData.splitAnswers) {
			// Splits op komma’s en maak uniek
			const uniqueAnswers = [...new Set(
				userAnswer
					.split(",")
					.map(answer => answer.trim().toUpperCase())
					.filter(a => a.length > 0)
			)];
			finalAnswer = uniqueAnswers.join(", ");
		} else {
			// Hele zin bewaren, zonder splitsen
			finalAnswer = userAnswer.trim();
		}

		const answersRef = collection(db, "answers");
		const q = query(answersRef,
			where("userId", "==", userId),
			where("questionId", "==", questionId)
		);

		try {
			const querySnapshot = await getDocs(q);
			if (!querySnapshot.empty) return;

			await addDoc(answersRef, {
				userId: userId,
				userRole: userRole,
				questionId: questionId,
				answer: finalAnswer,
				timestamp: serverTimestamp(),
			});

			const userAnswerField = document.getElementById("userAnswer");
			userAnswerField.setAttribute("readonly", "true");
			const submitButton = document.getElementById("submitAnswerButton");
			submitButton.disabled = true;
			saveTempAnswer(questionId, "");
			submitButton.innerText = "Reeds beantwoord";
		} catch (error) {
			console.error("Fout bij opslaan antwoord:", error);
		}
	}


    async function checkUserAnswer(questionId) {
		const userId = localStorage.getItem("userId");
		if (!userId || !questionId) return false;  // Als geen userId of questionId, return false

		const answersRef = collection(db, "answers");
		const q = query(answersRef, where("userId", "==", userId), where("questionId", "==", questionId));

		try {
			const querySnapshot = await getDocs(q);
			const userAnswerField = document.getElementById("userAnswer");
			const submitButton = document.getElementById("submitAnswerButton");

			if (!querySnapshot.empty) {
				const userAnswer = querySnapshot.docs[0].data().answer;
				userAnswerField.value = userAnswer;
				userAnswerField.setAttribute("readonly", "true");
				submitButton.style.display = "none";
				return true;  // De gebruiker heeft al geantwoord
			} else {
				return false; // De gebruiker heeft nog niet geantwoord
			}
		} catch (error) {
			console.error("Fout bij ophalen antwoorden:", error);
			return false;
		}
	}

    async function displayQuestion() {
		const questionElem = document.getElementById("questionDisplay");
		const answerContainer = document.getElementById("answerContainer");
		const userAnswerField = document.getElementById("userAnswer");
		const submitButton = document.getElementById("submitAnswerButton");
		
		const userId = localStorage.getItem("userId");

    // 🔒 Verberg vraag/antwoord als er nog geen geldige userId is
    if (!userId) {
        questionElem.style.display = "none";
        answerContainer.style.display = "none";
        return;
    } else {
        questionElem.style.display = "block";
        // Laat de container zelf bepalen of hij zichtbaar is o.b.v. actieve vraag
    }

		const q = query(collection(db, "questions"), where("isActive", "==", true));
		onSnapshot(q, (querySnapshot) => {
			if (!querySnapshot.empty) {
				querySnapshot.forEach((docSnap) => {
					const questionData = docSnap.data();
					const questionId = docSnap.id;

					questionElem.innerHTML = questionData.text || "Geen vraag ingesteld";
					questionElem.dataset.questionId = questionId;

					answerContainer.style.display = "block";

					// Controleer of de gebruiker al een antwoord heeft gegeven
					checkUserAnswer(questionId).then((isAnswered) => {
						if (!isAnswered) {
							// Alleen als de gebruiker nog niet geantwoord heeft, kan hij iets invullen
							userAnswerField.value = getTempAnswer(questionId);
							userAnswerField.removeAttribute("readonly");
							if (questionData.showWordCloud === false) {
								// Discreet aangeven dat er geen woordwolk komt
								userAnswerField.placeholder = "Woordenwolk wordt niet getoond";
							} else {
								userAnswerField.placeholder = questionData.splitAnswers
									? "Voer je antwoord in (meerdere antwoorden scheiden met een komma)"
									: "Voer je antwoord in";
							}
							submitButton.disabled = false;
							submitButton.innerText = "Bevestig Antwoord";
							submitButton.style.display = "inline";
						}
					});
				});
			} else {
				questionElem.innerHTML = "Geen actieve vraag!";
				answerContainer.style.display = "none";
			}
		});
	}



// Functie die controleert of de rol van de gebruiker is verlopen (24 uur na de eerste selectie)
async function isRoleExpired() {
    const userId = localStorage.getItem("userId");
    if (!userId) return true;  // Als geen userId aanwezig is, geef aan dat de rol verlopen is

    const participantsRef = collection(db, "participants");
    const q = query(participantsRef, where("userId", "==", userId));
    const querySnapshot = await getDocs(q);

    if (querySnapshot.empty) return true;  // Als de gebruiker niet bestaat, geef aan dat de rol verlopen is

    const userDoc = querySnapshot.docs[0];
    const savedTimestamp = userDoc.data().timestamp.toDate();  // Haal de timestamp op uit de database
    const currentTime = new Date();

    console.log('Role timestamp:', savedTimestamp);  // Debug log om de timestamp te zien
    console.log('Current time:', currentTime);

    // Controleer of de tijd sinds de laatste rolinstelling meer dan 24 uur is
    return (currentTime - savedTimestamp) > (24 * 60 * 60 * 1000);
}
	
</script>

</body>
</html>
