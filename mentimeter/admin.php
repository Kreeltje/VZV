<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="Cross-Origin-Opener-Policy" content="unsafe-none">
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; 
    script-src 'self' 'unsafe-inline' https://www.gstatic.com https://www.googleapis.com https://apis.google.com https://cdn.jsdelivr.net;
    style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com;
    font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net;
    img-src 'self' data:;
    connect-src 'self' https://identitytoolkit.googleapis.com https://firestore.googleapis.com;
    frame-src 'self' https://vzv-voetbal.firebaseapp.com;">
    <title>Admin - Vragen Beheren</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Importeer Firebase modules -->
    
</head>
<body class="container mt-4">

    <h2>Beheer Vragen</h2>

    <!-- Inlogknop -->
    <button id="googleSignIn" class="btn btn-primary">Inloggen met Google</button>
    <button id="googleSignOut" class="btn btn-secondary" style="display: none;">Uitloggen</button>

    <!-- Vragen beheren -->
	<div id="ShowAdmin">
	<button id="toggleWordsDisplayBtn" class="btn btn-primary">Toon woordenwolk</button>
    <div>
	
        <label for="questionInput">Nieuwe Vraag:</label>
        <input type="text" id="questionInput" class="form-control mb-2" placeholder="Typ je vraag...">
        <button id="addQuestionBtn" class="btn btn-primary w-100">Voeg Vraag Toe</button>
    </div>

    <h3 class="mt-4">Alle Vragen</h3>
    <table class="table">
        <tbody id="questionList">
            <!-- Vragen worden hier toegevoegd -->
        </tbody>
    </table>
	</div>
	<script type="module">
	let currentWordsVisible = true; // of false — maakt niet uit, wordt overschreven

	
        import { initializeApp } from "https://www.gstatic.com/firebasejs/9.6.10/firebase-app.js";
        import { getFirestore, collection, addDoc, deleteDoc, getDocs, writeBatch, onSnapshot, doc, setDoc, updateDoc, query, orderBy, getDoc } from "https://www.gstatic.com/firebasejs/9.6.10/firebase-firestore.js";
        import { getAuth, GoogleAuthProvider, signInWithPopup, onAuthStateChanged, signOut } from "https://www.gstatic.com/firebasejs/9.6.10/firebase-auth.js";

        // Firebase configuratie
        const firebaseConfig = {
            apiKey: "AIzaSyBznYOJmfbF4RhBMlIm15wZ-KhU-D_FSDE",
            authDomain: "vzv-voetbal.firebaseapp.com",
            projectId: "vzv-voetbal",
            storageBucket: "vzv-voetbal.firebasestorage.app",
            messagingSenderId: "62348028277",
            appId: "1:62348028277:web:3af295947650e1d7becb3c",
            measurementId: "G-J7NHG97ERS"
        };

        // Firebase initialiseren
        const app = initializeApp(firebaseConfig);
        const db = getFirestore(app); // Firebase Firestore initialiseren
        const auth = getAuth(app); // Firebase Authentication initialiseren
		const wordsDisplayRef = doc(db, "settings", "wordsDisplayStatus");

// Inloggen met Google
const provider = new GoogleAuthProvider();
document.getElementById("googleSignIn").addEventListener("click", () => {
    signInWithPopup(auth, provider)
        .then((result) => {
            console.log("Ingelogd als:", result.user.email);
            // ✅ Geen UI-manipulatie hier, dat doet onAuthStateChanged
        })
        .catch((error) => {
            console.error("Fout bij inloggen:", error);
            alert("Er is iets misgegaan met het inloggen. Probeer het opnieuw.");
        });
});

// Uitloggen
document.getElementById("googleSignOut").addEventListener("click", () => {
    signOut(auth).then(() => {
        console.log("Uitgelogd");
        location.reload(); // optioneel, kan ook weg
    }).catch((error) => {
        console.error("Fout bij uitloggen:", error);
    });
});

        // Functie om de vragen op te halen en weer te geven
        function loadQuestions() {
    const questionList = document.getElementById("questionList");

    // Start het ophalen van vragen
	onSnapshot(query(collection(db, "questions"), orderBy("order", "asc")), (snapshot) => {
        console.log('Vragen worden geladen...');
        questionList.innerHTML = ''; // Maak de lijst leeg

        if (snapshot.empty) {
            console.log('Geen vragen gevonden.');
        }

        snapshot.forEach((questionDoc) => {
            const questionData = questionDoc.data();
            const questionId = questionDoc.id;
            const questionText = questionData.text;
            const isChecked = questionData.isActive ? "checked" : "";
            const buttonText = questionData.isActive ? "Inactief" : "Actief";

            // Maak een nieuwe tabelrij voor de vraag
            const tr = document.createElement("tr");
            if (questionData.isActive) tr.classList.add("table-secondary");

            tr.innerHTML = `
                <td class="align-middle">
                    <button class="btn btn-danger btn-delete" data-id="${questionId}">
                        <i class="bi bi-trash3-fill"></i>
                    </button>
                </td>
                <td class="align-middle"><h4>${questionText}</h4></td>
                <td class="align-middle">
                    <input type="checkbox" class="btn-check toggle-status" id="question-${questionId}" autocomplete="off" data-id="${questionId}" ${isChecked}>
                    <label class="btn btn-outline-primary toggle-label" for="question-${questionId}" data-id="${questionId}">${buttonText}</label>
                </td>
            `;
            questionList.appendChild(tr);
        });

        // Event listener voor status toggle
        document.querySelectorAll(".toggle-status").forEach((checkbox) => {
            checkbox.addEventListener("change", async (event) => {
                const questionId = event.target.getAttribute("data-id");
                const newStatus = event.target.checked;
                await toggleQuestionStatus(questionId, newStatus);
            });
        });

        // Event listener voor verwijderknoppen
        document.getElementById("questionList").addEventListener("click", (event) => {
            const deleteButton = event.target.closest(".btn-delete");
            if (deleteButton) {
                const questionId = deleteButton.getAttribute("data-id");
                deleteQuestion(questionId);
            }
        });
    });
}



        // Functie om de status van een vraag bij te werken
        async function toggleQuestionStatus(questionId, newStatus) {
            const questionRef = doc(db, "questions", questionId);
            const batch = writeBatch(db);

            if (newStatus) {
                // Zet andere vragen uit als de status wordt veranderd
                const querySnapshot = await getDocs(collection(db, "questions"));
                querySnapshot.forEach((docSnap) => {
                    batch.update(doc(db, "questions", docSnap.id), { isActive: false });
                });
            }

            // Zet de geselecteerde vraag actief of inactief
            batch.update(questionRef, { isActive: newStatus });
            await batch.commit();
            console.log("Vraagstatus succesvol bijgewerkt.");
			
        }

        // Functie om een vraag te verwijderen
        async function deleteQuestion(questionId) {
            try {
                await deleteDoc(doc(db, "questions", questionId));
                console.log("Vraag succesvol verwijderd:", questionId);
            } catch (error) {
                console.error("Fout bij het verwijderen van de vraag:", error);
            }
        }

        // Controleer inlogstatus bij pagina-laad
        onAuthStateChanged(auth, (user) => {
			const allowedAdmins = ["krijnwijnker@gmail.com"];
		if (user && allowedAdmins.includes(user.email)) {
			console.log("Ingelogd als:", user.email);
			document.getElementById("googleSignIn").style.display = "none";
			document.getElementById("googleSignOut").style.display = "block";
			document.getElementById("ShowAdmin").style.display = "block";
			
			loadQuestions();
			updateWordsButtonState(); 
		} else {
			console.log("Niet ingelogd");
			document.getElementById("googleSignIn").style.display = "block";
			document.getElementById("googleSignOut").style.display = "none";
			document.getElementById("ShowAdmin").style.display = "none";
		}
	});

		
		document.getElementById("addQuestionBtn").addEventListener("click", async () => {
    const questionInput = document.getElementById("questionInput");
    const questionText = questionInput.value.trim();

    if (questionText) {
        try {
            // Haal de hoogste huidige volgorde op
            const questionsSnapshot = await getDocs(collection(db, "questions"));
            let maxOrder = 0;
            questionsSnapshot.forEach((docSnap) => {
                const questionData = docSnap.data();
                if (questionData.order > maxOrder) {
                    maxOrder = questionData.order;
                }
            });

            // Voeg de nieuwe vraag toe met de juiste volgorde
            await addDoc(collection(db, "questions"), {
                text: questionText,
                isActive: false,
                order: maxOrder + 1 // Volgende volgorde
            });

            console.log("Vraag succesvol toegevoegd!");
            questionInput.value = ""; // Inputveld leegmaken
        } catch (error) {
            console.error("Fout bij toevoegen van vraag:", error);
        }
    } else {
        alert("Voer een vraag in voordat je deze toevoegt.");
    }
});

function createMoveButtons(questionId, currentOrder) {
    const moveUpButton = document.createElement('button');
    moveUpButton.classList.add("btn", "btn-warning", "btn-sm");
    moveUpButton.innerHTML = "<i class='bi bi-arrow-up'></i>";
    moveUpButton.onclick = () => moveQuestion(questionId, currentOrder, 'up');

    const moveDownButton = document.createElement('button');
    moveDownButton.classList.add("btn", "btn-warning", "btn-sm");
    moveDownButton.innerHTML = "<i class='bi bi-arrow-down'></i>";
    moveDownButton.onclick = () => moveQuestion(questionId, currentOrder, 'down');

    return [moveUpButton, moveDownButton];
}

// Functie om de vraag omhoog of omlaag te verplaatsen
async function moveQuestion(questionId, currentOrder, direction) {
    const batch = writeBatch(db);
    
    const targetOrder = direction === 'up' ? currentOrder - 1 : currentOrder + 1;
    
    // Vind de vraag met het doelvolgorde
    const querySnapshot = await getDocs(collection(db, "questions"));
    querySnapshot.forEach((docSnap) => {
        const questionData = docSnap.data();
        const docRef = doc(db, "questions", docSnap.id);

        if (questionData.order === targetOrder) {
            // Als de doelvolgorde gevonden is, update deze vraag
            batch.update(docRef, { order: currentOrder });
        }
        if (docSnap.id === questionId) {
            // Update de huidige vraag
            batch.update(docRef, { order: targetOrder });
        }
    });

    await batch.commit();
    console.log("Vraag succesvol verplaatst.");
}


// Event listener voor de knop
document.getElementById('toggleWordsDisplayBtn').addEventListener('click', async function () {
    try {
        const newState = !currentWordsVisible; // ✅ altijd actueel
        await setDoc(wordsDisplayRef, { visible: newState });
        // update globale status meteen zodat de knop direct correct reageert
        currentWordsVisible = newState;
    } catch (error) {
        console.error("Fout bij het toggelen van de zichtbaarheid:", error);
    }
});

onSnapshot(wordsDisplayRef, (docSnap) => {
    const btn = document.getElementById('toggleWordsDisplayBtn');
    const wordsDisplayElem = document.getElementById("wordsDisplay");

    if (docSnap.exists()) {
        const visible = docSnap.data().visible;

        btn.textContent = visible ? "Verberg woordenwolk" : "Toon woordenwolk";
        wordsDisplayElem.style.display = visible ? "block" : "none";

        if (visible) displayWordCloud();

        currentWordsVisible = visible; // ✅ houd globale status up-to-date
    }
});



async function updateWordsButtonState() {
    try {
        const docSnap = await getDoc(wordsDisplayRef);
        if (docSnap.exists()) {
            const visible = docSnap.data().visible;
            const btn = document.getElementById('toggleWordsDisplayBtn');
            btn.textContent = visible ? "Verberg woordenwolk" : "Toon woordenwolk";
            currentWordsVisible = visible;
        }
    } catch (error) {
        console.error("Fout bij ophalen woordenwolkstatus:", error);
    }
}



    </script>
</body>
</html>
