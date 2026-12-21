<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Woordenwolk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Gabarito:wght@800&display=swap" rel="stylesheet">
<style>
	#qrContainer {
    display: flex;
    flex-direction: column; /* Zet de inhoud onder elkaar */
    justify-content: center; /* Verticaal centreren */
    align-items: center; /* Horizontaal centreren */
    height: 100vh; /* Hele scherm vullen */
    text-align: center; /* Tekst centreren */
}

#qrContainer h1 {
    margin-top: 20px; /* Extra ruimte boven de tekst */
    font-family: 'Gabarito', sans-serif;
}
h1 {
	font-size: calc(1.375rem + 1.7vw) !important;
}
#wordsDisplay {
  position: relative;
  overflow: hidden;
}

/* Pseudo-element met background-image */
#wordsDisplay::before {
  content: "";
  position: absolute;
  top: 50%;
  left: 50%;
  width: 50%;               /* 50% van de divbreedte */
  height: 50%;              /* hoogte evenredig met breedte */
  transform: translate(-50%, -50%);
  background-image: url('../images/logo.png');
  background-size: contain; /* houdt aspect ratio */
  background-repeat: no-repeat;
  background-position: center;
  opacity: 0.05;            /* licht zichtbaar */
  pointer-events: none;
  z-index: 0;               /* achter de tekst */
}

/* Zorg dat de tekst boven het logo blijft */
#wordsDisplay > * {
  position: relative;
  z-index: 1;
}

</style>
</head>
<body>
<div class="container-fluid d-flex flex-column p-0" style="height: 100vh;">
    <div id="qrContainer">
        <img id="qrCode" src="" alt="QR-code wordt geladen...">
        <h1 style="font-family: 'Gabarito';" class="text-danger text-uppercase">Scan om deel te nemen</h1>
    </div>
	<div class="m-0 p-0 shadow-sm w-100 bg-light">
		<h1 id="questionDisplay" style="font-family: 'Gabarito';" class="text-center my-4 text-uppercase text-danger"></h1>
	</div>
    <!-- Woordwolk onder de vraag -->
    <div id="wordsDisplay" class="flex-fill">
		
	</div>
</div>

</body>

<script src="https://cdnjs.cloudflare.com/ajax/libs/wordcloud2.js/1.2.3/wordcloud2.min.js" integrity="sha512-Z3C1KmekL9Viwcy/nng92qSp38xtS3AP83/hUQBfHPEU5Iz77TJ5OScaOxDHfpMfUGmwDvC/1pr6bQIAtbYFIw==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdn.jsdelivr.net/npm/chroma-js@2.1.0/chroma.min.js"></script>

<script type="module">
import { initializeApp } from "https://www.gstatic.com/firebasejs/9.6.10/firebase-app.js";
import { getFirestore, collection, query, where, onSnapshot, getDocs, doc, Timestamp } from "https://www.gstatic.com/firebasejs/9.6.10/firebase-firestore.js";

const firebaseConfig = {
    apiKey: "AIzaSyBznYOJmfbF4RhBMlIm15wZ-KhU-D_FSDE",
    authDomain: "vzv-voetbal.firebaseapp.com",
    projectId: "vzv-voetbal",
    storageBucket: "vzv-voetbal.firebasestorage.app",
    messagingSenderId: "62348028277",
    appId: "1:62348028277:web:3af295947650e1d7becb3c",
    measurementId: "G-J7NHG97ERS"
};

const app = initializeApp(firebaseConfig);
const db = getFirestore(app);
const wordsDisplayRef = doc(db, "settings", "wordsDisplayStatus");

// ✅ Genereer een QR-code met de sessie-link
function generateQRCode() {
    const qrImage = document.getElementById("qrCode");
    const sessionURL = window.location.origin + window.location.pathname.replace(/[^/]*$/, "user.php"); // Vervangt het huidige bestand met user.php
    qrImage.src = `https://api.qrserver.com/v1/create-qr-code/?size=500x500&data=${encodeURIComponent(sessionURL)}`;
}

// Functie om de actieve vraag weer te geven en de woordwolk alleen als de vraag actief is
let activeQuestionId = null; // Variabele voor het opslaan van de actieve vraag ID

// Functie om de actieve vraag weer te geven
async function displayQuestion() {
    const questionElem = document.getElementById("questionDisplay");
    const qrContainer = document.getElementById("qrContainer");
    const wordsDisplayElem = document.getElementById("wordsDisplay");
	

    // Luister realtime naar alle vragen
    const q = query(collection(db, "questions"));
    onSnapshot(q, (querySnapshot) => {
        querySnapshot.forEach(docSnap => {
            const data = docSnap.data();

            if (data.isActive) {
                // Nieuwe of actieve vraag
                if (activeQuestionId !== docSnap.id) {
					// Nieuwe actieve vraag
					
					// ❌ Stop oude countdown en verwijder container
					if (countdownAnimationFrame) {
						cancelAnimationFrame(countdownAnimationFrame);
						countdownAnimationFrame = null;
					}
					if (countdownContainer) {
						countdownContainer.remove();
						countdownContainer = null;
					}

					// ❌ Woordwolk container leegmaken
					const wordsDisplayElem = document.getElementById("wordsDisplay");
					wordsDisplayElem.innerHTML = "";

					activeQuestionId = docSnap.id;
					window.activeQuestionData = data;
					questionElem.innerHTML = data.text || "";

					// QR verbergen
					qrContainer.style.display = "none";

					const showWC = data.showWordCloud ?? true; // default true als niet aanwezig

					if (showWC) {
						wordsDisplayElem.style.display = "block";
						if (!wordsDisplayElem.dataset.adminVisible) {
							showCountdownAndWordCloud(30);
						}
						const counterElem = document.getElementById("answerCounter");
						if (counterElem) counterElem.style.display = "block";
					} else {
						wordsDisplayElem.style.display = "none";
						const counterElem = document.getElementById("answerCounter");
						if (counterElem) counterElem.style.display = "none";
					}
				}

            } else if (activeQuestionId === docSnap.id && !data.isActive) {
                // Oude actieve vraag wordt gedeactiveerd
                activeQuestionId = null;
                questionElem.innerHTML = "";

                // Woordwolk verbergen
                wordsDisplayElem.style.display = "none";

                // QR weer in beeld brengen (met al je bestaande styling)
                qrContainer.style.display = "flex";
                qrContainer.style.justifyContent = "center";
                qrContainer.style.alignItems = "center";
                qrContainer.style.height = "100vh";
            }
        });
    });
}



// Functie om antwoorden op te halen en de woordwolk te genereren
function displayWordCloud() {
    console.log("🔄 displayWordCloud() wordt aangeroepen...");
    const wordsDisplayElem = document.getElementById("wordsDisplay");
	
	// ✅ Leeg de container zodat oude woorden verdwijnen
    wordsDisplayElem.innerHTML = "";

    if (!activeQuestionId) {
        console.warn("❌ Geen actieve vraag gevonden, kan geen antwoorden ophalen.");
        return;
    }

    const answersRef = collection(db, "answers");
	
	// Verkrijg de huidige datum
    const today = new Date();
    const startOfDay = new Date(today.getFullYear(), today.getMonth(), today.getDate()); // Start van de dag (middernacht)
    const endOfDay = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 23, 59, 59, 999); // Einde van de dag (23:59:59)
	// ✅ Simuleer vaste datum (jaar, maandIndex, dag)
	//const simulatedDate = new Date(2025, 9, 9); // maand is 0-based → 9 = oktober
	//const startOfDay = new Date(simulatedDate.getFullYear(), simulatedDate.getMonth(), simulatedDate.getDate());
	//const endOfDay = new Date(simulatedDate.getFullYear(), simulatedDate.getMonth(), simulatedDate.getDate(), 23, 59, 59, 999);


    // Pas de query aan om alleen antwoorden van vandaag te halen
    const q = query(answersRef, 
        where("questionId", "==", activeQuestionId),
        where("timestamp", ">=", startOfDay),
        where("timestamp", "<=", endOfDay)
    );

    onSnapshot(q, (querySnapshot) => {
        console.log("📡 Real-time update ontvangen!");

        const wordFrequency = {};

        querySnapshot.forEach((doc) => {
            console.log("✅ Antwoord ontvangen:", doc.data());
            const answer = doc.data().answer;

// Vraag ophalen om te zien of splitAnswers actief is
// (cache eventueel de vraag in een global var bij displayQuestion)
const shouldSplit = window.activeQuestionData?.splitAnswers ?? true;

if (shouldSplit) {
    const words = answer
        .split(",")
        .map(word => word.trim().toUpperCase())
        .filter(word => word.length > 0);

    words.forEach(word => {
        wordFrequency[word] = (wordFrequency[word] || 0) + 1;
    });
} else {
    const word = answer.trim().toUpperCase();
    if (word.length > 0) {
        wordFrequency[word] = (wordFrequency[word] || 0) + 1;
    }
}


        });

        // Definieer de kleurenschaal van Chroma.js
        const colorScale = chroma.scale(['#FF0000', '#00FF00', '#0000FF']).mode('lab').domain([1, 10]);

        // Maak een lijst van woorden met frequentie en kleur
        const wordArray = Object.keys(wordFrequency).map(word => {
            return [word, wordFrequency[word], colorScale(wordFrequency[word]).hex()];
        });

        console.log("🌩️ Nieuwe woordwolk data:", wordArray);
		
		 // Stop als er geen woorden zijn
        if (wordArray.length === 0) {
            console.warn("❌ Geen woorden om weer te geven!");
            wordsDisplayElem.innerHTML = "<p style='text-align:center;'></p>";
            return;
        }

        // **Responsive instellingen**
        const containerWidth = wordsDisplayElem.clientWidth;
const containerHeight = wordsDisplayElem.clientHeight;

// Maximaal lettertype: 10% van de containerhoogte
const maxFontSize = containerHeight * 0.1;
const minFontSize = 12;

// Bepaal maximale en minimale frequentie
const maxFreq = Math.max(...wordArray.map(w => w[1]));
const minFreq = Math.min(...wordArray.map(w => w[1]));

// Weight factor voor WordCloud2
const weightFactor = freq => {
    if (maxFreq === minFreq) return minFontSize;
    return minFontSize + ((freq - minFreq) / (maxFreq - minFreq)) * (maxFontSize - minFontSize);
};

WordCloud(wordsDisplayElem, {
    list: wordArray,
    gridSize: Math.max(5, containerWidth / 50), // kleiner gridSize = dichter op elkaar
    weightFactor: weightFactor,
    fontFamily: "Gabarito",
    rotateRatio: 0,
    color: word => wordArray.find(w => w[0] === word)?.[2] || "#333",
    backgroundColor: "transparent",
    shrinkToFit: true
});


    });
}

// **Voeg een event listener toe om de woordenwolk te refreshen bij resize**
window.addEventListener("resize", debounce(displayWordCloud, 300));

/**
 * Functie om de aanroep van displayWordCloud() te debouncen,
 * zodat het niet te vaak wordt aangeroepen bij het resizen van het scherm.
 */
function debounce(func, wait) {
    let timeout;
    return function (...args) {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), wait);
    };
}


// Genereer de QR-code en controleer sessiestatus bij het laden van de pagina
document.addEventListener("DOMContentLoaded", function () {
    generateQRCode();
    displayQuestion(); // Zorg ervoor dat de vraag correct wordt weergegeven
});


// Luister realtime naar zichtbaarheid
onSnapshot(wordsDisplayRef, (docSnap) => {
    const wordsDisplayDiv = document.getElementById("wordsDisplay");

    if (docSnap.exists()) {
        const visible = docSnap.data().visible;
        console.log("Realtime zichtbaarheid:", visible);
        wordsDisplayDiv.style.display = visible ? "block" : "none";

        // ✅ Start/stop woordwolk bij zichtbaarheid
        if (visible) {
            displayWordCloud();
        }
    }
});

let countdownAnimationFrame = null;
let countdownContainer = null;

function showCountdownAndWordCloud(seconds) {
    const wordsDisplayElem = document.getElementById("wordsDisplay");

    if (countdownAnimationFrame) {
        cancelAnimationFrame(countdownAnimationFrame);
        countdownAnimationFrame = null;
        if (countdownContainer) countdownContainer.remove();
    }

    if (wordsDisplayElem.dataset.adminVisible) return;

    // Container
    countdownContainer = document.createElement("div");
    countdownContainer.style.position = "fixed";
    countdownContainer.style.bottom = "1rem";
    countdownContainer.style.right = "1rem";
    countdownContainer.style.width = "150px";  // iets groter
    countdownContainer.style.height = "150px";
    countdownContainer.style.zIndex = "9999";
    wordsDisplayElem.appendChild(countdownContainer);

    const svgNS = "http://www.w3.org/2000/svg";
    let svg = document.createElementNS(svgNS, "svg");
    svg.setAttribute("width", "150");
    svg.setAttribute("height", "150");

    // Achtergrond cirkel
    let bgCircle = document.createElementNS(svgNS, "circle");
    bgCircle.setAttribute("cx", "75");
    bgCircle.setAttribute("cy", "75");
    bgCircle.setAttribute("r", "65");
    bgCircle.setAttribute("stroke", "#ddd");
    bgCircle.setAttribute("stroke-width", "10");
    bgCircle.setAttribute("fill", "none");
    svg.appendChild(bgCircle);

    // Voorgrond cirkel
    let fgCircle = document.createElementNS(svgNS, "circle");
    fgCircle.setAttribute("cx", "75");
    fgCircle.setAttribute("cy", "75");
    fgCircle.setAttribute("r", "65");
    fgCircle.setAttribute("stroke", "#dc3546");
    fgCircle.setAttribute("stroke-width", "10");
    fgCircle.setAttribute("fill", "none");
    fgCircle.setAttribute("stroke-dasharray", 2 * Math.PI * 65);
    fgCircle.setAttribute("stroke-dashoffset", 2 * Math.PI * 65);
    fgCircle.setAttribute("transform", "rotate(-90 75 75)");
    svg.appendChild(fgCircle);

    countdownContainer.appendChild(svg);

    // Tekst in het midden
    let timerText = document.createElement("div");
    timerText.style.position = "absolute";
    timerText.style.top = "50%";
    timerText.style.left = "50%";
    timerText.style.transform = "translate(-50%, -50%)";
    timerText.style.fontSize = "2rem"; // iets groter
    timerText.style.fontWeight = "bold";
    timerText.style.color = "#555";
    countdownContainer.appendChild(timerText);

    const startTime = Date.now();

function updateTimer() {
    const elapsed = (Date.now() - startTime) / 1000;
    const remaining = Math.max(0, seconds - elapsed);
    const progress = remaining / seconds;

    timerText.textContent = Math.ceil(remaining);
    fgCircle.setAttribute("stroke-dashoffset", 2 * Math.PI * 65 * progress);

    if (remaining <= 0) {
        clearInterval(timerInterval);
        countdownContainer.remove();
        countdownContainer = null;
        displayWordCloud();
    }
}

// ✅ Gebruik setInterval i.p.v. requestAnimationFrame
const timerInterval = setInterval(updateTimer, 1000 / 30); // 30x per seconde
updateTimer();

}

function trackTodaysParticipantsAndAnswers() {
    const participantsRef = collection(db, "participants");
    const answersRef = collection(db, "answers");

    let counterElem = document.getElementById("answerCounter");
    if (!counterElem) {
        counterElem = document.createElement("div");
        counterElem.id = "answerCounter";
		counterElem.classList.add("text-uppercase", "shadow-sm", "rounded", "bg-light", "text-dark", "d-print-none");
        counterElem.style.position = "fixed";
		counterElem.style.bottom = "1rem";
		counterElem.style.left = "50%";
		counterElem.style.transform = "translateX(-50%)"; // ✅ centreert horizontaal
        counterElem.style.background = "rgba(255,255,255,0.9)";
        counterElem.style.padding = "0.8rem 1.2rem";
        counterElem.style.fontFamily = "Gabarito";
        counterElem.style.fontWeight = "600";
        counterElem.style.fontSize = "1.1rem";
        counterElem.style.zIndex = "9999";
        counterElem.style.textAlign = "left";
        document.body.appendChild(counterElem);
    }

    let todaysParticipants = [];
    let todaysAnswers = [];

    // Realtime: alle deelnemers
    onSnapshot(participantsRef, (snap) => {
		const today = new Date();
		const startOfDay = new Date(today.getFullYear(), today.getMonth(), today.getDate());
		const endOfDay = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 23, 59, 59, 999);

		todaysParticipants = snap.docs
			.map(d => ({ id: d.id, ...d.data() }))
			.filter(p => {
				const t = p.timestamp.toDate();
				return t >= startOfDay && t <= endOfDay;
			});

		updateCounter();
	});

    // Realtime: antwoorden
    onSnapshot(answersRef, (snap) => {
        todaysAnswers = snap.docs.map(d => d.data());
        updateCounter();
    });

    // Functie om de teller te updaten voor de huidige actieve vraag
    function updateCounter() {
        

        const today = new Date();
        const startOfDay = new Date(today.getFullYear(), today.getMonth(), today.getDate());
        const endOfDay = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 23, 59, 59, 999);

        // Filter antwoorden van de actieve vraag vandaag
        const todaysAnswersForQuestion = todaysAnswers.filter(a =>
            a.questionId === activeQuestionId &&
            a.timestamp.toDate() >= startOfDay &&
            a.timestamp.toDate() <= endOfDay
        );

        const answeredCount = todaysParticipants.filter(p =>
            todaysAnswersForQuestion.some(a => a.userId === p.userId)
        ).length;

        const totalParticipants = todaysParticipants.length;
		
		if (!activeQuestionId) {
			counterElem.innerHTML = `${totalParticipants} deelnemers`;
		} else {
            counterElem.innerHTML = `${answeredCount} / ${totalParticipants} antwoorden`;
        }
    }

    // Eventlistener voor vraagwissel
    const observer = new MutationObserver(() => {
        updateCounter();
    });

    const questionElem = document.getElementById("questionDisplay");
    if (questionElem) {
        observer.observe(questionElem, { childList: true, subtree: true });
    }
}

// Start tracking bij DOM load
document.addEventListener("DOMContentLoaded", () => {
    trackTodaysParticipantsAndAnswers();
});



</script>


</html>
