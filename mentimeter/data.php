<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>VZV Visie</title>

<!-- Bootstrap CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/v/bs5/jq-3.7.0/jszip-3.10.1/dt-2.3.4/b-3.2.5/b-html5-3.2.5/datatables.min.css" rel="stylesheet" integrity="sha384-CXVM55PTXnFOpIoXYXUi107kenru67r7wYCt98DH7qVviWKUVFyHGpeQmzOQA8jX" crossorigin="anonymous">
 


<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<!-- noUiSlider -->
<link href="https://cdnjs.cloudflare.com/ajax/libs/noUiSlider/15.7.0/nouislider.min.css" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/noUiSlider/15.7.0/nouislider.min.js"></script>

<!-- Firebase SDK -->
<script type="module" src="https://www.gstatic.com/firebasejs/11.0.1/firebase-app.js"></script>
<script type="module" src="https://www.gstatic.com/firebasejs/11.0.1/firebase-firestore.js"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js" integrity="sha384-VFQrHzqBh5qiJIU0uGU5CIW3+OWpdGGJM9LBnGbuIH2mkICcFZ7lPd/AAtI7SNf7" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js" integrity="sha384-/RlQG9uf0M2vcTw3CX7fbqgbj/h8wKxw7C3zu9/GxcBPRKOEcESxaxufwRXqzq6n" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/v/bs5/jq-3.7.0/jszip-3.10.1/dt-2.3.4/b-3.2.5/b-html5-3.2.5/datatables.min.js" integrity="sha384-fHUqX+bClxPmGfORNNRdubtLwoGxouFZ8osNwBvuhvApFOsOV4ucwNqEkfn2MjyE" crossorigin="anonymous"></script>

</head>
<body class="bg-light">
<div class="container py-4">
<h1 class="mb-4 text-center">VZV Visie</h1>

<!-- Filters -->
<div class="card p-3 mb-4 shadow-sm">
  <div class="row g-3 align-items-center">
    <div class="col-md-3">
      <label class="form-label">Vraag</label>
      <select id="questionFilter" class="form-select">
        <option value="">-- Alle vragen --</option>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label">Rol</label>
      <select id="roleFilter" class="form-select">
        <option value="">-- Alle rollen --</option>
      </select>
    </div>
    <div class="col-md-5">
      <label class="form-label">Leeftijd</label>
      <div id="ageSlider"></div>
      <div class="d-flex justify-content-between mt-1">
        <span id="minAgeLabel">0</span>
        <span id="maxAgeLabel">100</span>
      </div>
    </div>
  </div>
</div>

<!-- Tabel -->
<div class="card p-3 shadow-sm mb-4">
  <h5 class="mb-3">Resultaten</h5>
  <div class="table-responsive">
    <table class="table  table-striped" id="resultsTable">
      <thead class="table-dark">
        <tr>
          <th>Antwoord</th>
          <th>Leeftijd</th>
          <th>Rol</th>
          <th>Datum</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- Grafiek -->
<div class="card p-3 shadow-sm">
  <h5 class="mb-3">Verdeling van antwoorden</h5>
  <canvas id="chartCanvas" height="120"></canvas>
</div>
</div>
<script type="module">
import { initializeApp } from "https://www.gstatic.com/firebasejs/11.0.1/firebase-app.js";
import { getFirestore, collection, getDocs } from "https://www.gstatic.com/firebasejs/11.0.1/firebase-firestore.js";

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

// Elementen
const questionSelect = document.getElementById("questionFilter");
const roleSelect = document.getElementById("roleFilter");
const ageSlider = document.getElementById("ageSlider");
const minAgeLabel = document.getElementById("minAgeLabel");
const maxAgeLabel = document.getElementById("maxAgeLabel");
const chartCanvas = document.getElementById("chartCanvas");

let chartInstance;
let dataTableInstance;
let questionMap = {};
let participantMap = {};
let answers = [];
let minAge = 0;
let maxAge = 100;
const fixedDate = "2025-10-09";

// 🔹 Probeer lokale JSON te laden
async function tryLoadLocalJSON() {
  try {
    const response = await fetch("./firestore_data.json");
    if (!response.ok) throw new Error("Geen lokaal JSON-bestand gevonden");
    const data = await response.json();
    console.log("✅ Lokale JSON geladen");
    return data;
  } catch {
    console.warn("⚠️ Geen lokaal JSON, ophalen uit Firestore...");
    return null;
  }
}

// 🔹 Sla data lokaal op als JSON-bestand
function saveLocalJSON(data) {
  const blob = new Blob([JSON.stringify(data, null, 2)], { type: "application/json" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = "firestore_data.json";
  a.click();
  URL.revokeObjectURL(url);
  console.log("💾 Data opgeslagen als firestore_data.json");
}

// 🔹 Ophalen van Firestore
async function loadFromFirestore() {
  const qSnap = await getDocs(collection(db, "questions"));
  const aSnap = await getDocs(collection(db, "answers"));
  const pSnap = await getDocs(collection(db, "participants"));

  const questions = qSnap.docs.map(doc => ({
    id: doc.id,
    ...doc.data()
  }));

  const participants = pSnap.docs.map(doc => ({
    id: doc.id,
    ...doc.data()
  }));

  const answers = aSnap.docs.map(doc => ({
    id: doc.id,
    ...doc.data(),
    timestamp: doc.data().timestamp?.toDate() || null
  }));

  return { questions, answers, participants };
}

// 🔹 Data inladen (lokaal of Firestore)
async function loadData() {
  let data = await tryLoadLocalJSON();
  if (!data) {
    data = await loadFromFirestore();
    saveLocalJSON(data);
  }
  setupData(data);
}

// 🔹 Verwerk data naar onze mappen en lijsten
function setupData(data) {
  questionMap = {};
  participantMap = {};
  answers = [];

  // vragen
  data.questions.forEach(q => {
    questionMap[q.id] = { text: q.text, splitAnswers: q.splitAnswers || false };
    const opt = document.createElement("option");
    opt.value = q.id;
    opt.textContent = q.text;
    questionSelect.appendChild(opt);
  });

  // deelnemers
  const roles = new Set();
  const ages = [];

  data.participants.forEach(p => {
    participantMap[p.userId] = p;
    if (p.role) roles.add(p.role);
    if (p.age && p.age > 0) ages.push(p.age);
  });

  Array.from(roles).sort().forEach(role => {
    const opt = document.createElement("option");
    opt.value = role;
    opt.textContent = role.charAt(0).toUpperCase() + role.slice(1);
    roleSelect.appendChild(opt);
  });

  const minAgeValue = Math.min(...ages);
  const maxAgeValue = Math.max(...ages);
  minAge = minAgeValue;
  maxAge = maxAgeValue;

  noUiSlider.create(ageSlider, {
    start: [minAge, maxAge],
    connect: true,
    range: { min: minAgeValue, max: maxAgeValue },
    step: 1,
    tooltips: [true, true],
    format: {
      to: value => Math.round(value),
      from: value => Number(value)
    }
  });

  ageSlider.noUiSlider.on("update", (values) => {
    minAge = Number(values[0]);
    maxAge = Number(values[1]);
    minAgeLabel.textContent = minAge;
    maxAgeLabel.textContent = maxAge;
    showResults();
  });

  // antwoorden
  data.answers.forEach(d => {
    const participant = participantMap[d.userId];
    if (!participant) return;
    answers.push({
      questionId: String(d.questionId),
      answer: d.answer,
      timestamp: d.timestamp ? new Date(d.timestamp) : null,
      role: participant.role,
      age: participant.age
    });
  });

  showResults();
}

// 🔹 Resultaten tonen
function showResults() {
  const selectedQuestion = questionSelect.value;
  const selectedRole = roleSelect.value.toLowerCase();

  const filtered = answers.filter(a => {
    if (selectedQuestion && a.questionId !== selectedQuestion) return false;
    if (selectedRole && a.role.toLowerCase() !== selectedRole) return false;
    const dateStr = a.timestamp?.toISOString().split("T")[0];
    if (dateStr !== fixedDate) return false;
    if (a.age < minAge || a.age > maxAge) return false;
    return true;
  });

  const chartData = {};
  const tableData = [];

  filtered.forEach(a => {
    const q = questionMap[a.questionId];
    const shouldSplit = q?.splitAnswers || false;
    const splitAnswers = (shouldSplit ? a.answer.split(",") : [a.answer])
      .map(ans => ans.trim())
      .filter(ans => ans && ![".", "-", "?"].includes(ans) && /[a-zA-Z0-9]/.test(ans));

    splitAnswers.forEach(ans => {
      tableData.push([ans, a.age, a.role, a.timestamp.toLocaleDateString()]);
      chartData[ans] = (chartData[ans] || 0) + 1;
    });
  });

  updateChart(chartData);

  if (!dataTableInstance) {
    dataTableInstance = $("#resultsTable").DataTable({
      data: tableData,
      columns: [
        { title: "Antwoord" },
        { title: "Leeftijd" },
        { title: "Rol" },
        { title: "Datum" }
      ],
      dom:
        "<'row mb-3'<'col-sm-12 col-md-6'B><'col-sm-12 col-md-6'f>>" +
        "<'row'<'col-sm-12'tr>>" +
        "<'row mt-3'<'col-sm-12 col-md-6'i><'col-sm-12 col-md-6'p>>",
      buttons: ["copyHtml5", "excelHtml5", "csvHtml5", "pdfHtml5"],
      paging: true,
      pageLength: 10
    });
  } else {
    dataTableInstance.clear();
    dataTableInstance.rows.add(tableData);
    dataTableInstance.draw();
  }
}

// 🔹 Update Chart
function updateChart(data) {
  const labels = Object.keys(data);
  const values = Object.values(data);
  if (chartInstance) chartInstance.destroy();

  chartInstance = new Chart(chartCanvas, {
    type: "bar",
    data: {
      labels,
      datasets: [{
        label: "Aantal antwoorden",
        data: values,
        backgroundColor: "rgba(54,162,235,0.6)"
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true } }
    }
  });
}

// 🔹 Init
loadData();

questionSelect.addEventListener("change", showResults);
roleSelect.addEventListener("change", showResults);
</script>




</body>
</html>
