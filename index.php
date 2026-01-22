<?php
if (isset($_GET['action']) && $_GET['action'] === 'log') {
    header('Content-Type: application/json');
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: [];

    $host = 'localhost';
    $user = 'root';      
    $pass = 'ScoobyM@0209'; 
    $db   = 'thekings_escape';
    $dsn  = "mysql:host=$host;dbname=$db;charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS chessboard_positions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                move_number INT NOT NULL,
                piece_type VARCHAR(10) NOT NULL,
                position_x INT NOT NULL,
                position_y INT NOT NULL,
                is_enemy BOOLEAN NOT NULL
            );
        ");

        $stmt = $pdo->prepare("INSERT INTO chessboard_positions
            (move_number, piece_type, position_x, position_y, is_enemy)
            VALUES (:move, 'King', :x, :y, 0)");
        $stmt->execute([
            ':move' => $data['move'] ?? 0,
            ':x'    => $data['king']['x'] ?? 0,
            ':y'    => $data['king']['y'] ?? 0
        ]);

        if (!empty($data['enemies'])) {
            $stmtE = $pdo->prepare("INSERT INTO chessboard_positions
                (move_number, piece_type, position_x, position_y, is_enemy)
                VALUES (:move, :piece, :x, :y, 1)");
            foreach ($data['enemies'] as $enemy) {
                $stmtE->execute([
                    ':move'  => $data['move'] ?? 0,
                    ':piece' => $enemy['type'] ?? 'Pawn',
                    ':x'     => $enemy['x'] ?? 0,
                    ':y'     => $enemy['y'] ?? 0
                ]);
            }
        }

        echo json_encode(['ok' => true]);
    } catch (Throwable $th) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $th->getMessage()]);
    }
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>The King’s Escape</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <style>
    :root { --size: 64px; }
    body{
      font-family: system-ui, Arial, sans-serif; background:#f5f7fb;
      display:flex; justify-content:center; padding:24px;
    }
    .wrap{ display:flex; gap:36px; align-items:flex-start; }
    h1{ margin:0 0 8px; }
    .topline{ margin:8px 0 16px; color:#222; }
    .board{
      display:grid; grid-template-columns:repeat(8,var(--size)); grid-template-rows:repeat(8,var(--size));
      border:3px solid #000; background:#000;
      box-shadow:0 6px 20px rgba(0,0,0,.15); user-select:none;
    }
    .cell{
      width:var(--size); height:var(--size); display:flex; justify-content:center; align-items:center;
      font-size:36px; cursor:pointer; position:relative;
    }
    .white{background:#fff;} .black{background:#111;color:#f3f3f3;}
    .hint::after{
      content:''; width:18px; height:18px; border-radius:50%;
      position:absolute; background:rgba(46,204,113,.75);
    }
    .legend{
      width:340px; background:#fff; border-radius:12px; padding:18px 18px 22px;
      box-shadow:0 6px 20px rgba(0,0,0,.12);
    }
    .legend h2{ margin:8px 0 8px; font-size:18px; }
    .legend ul{ margin:6px 0 0 18px; }
    .btn{
      display:inline-block; padding:10px 16px; border:none; border-radius:10px; cursor:pointer;
      background:#111; color:#fff; font-weight:600;
    }
    .btn.secondary{ background:#444; }
    .pill{ display:inline-block; padding:2px 8px; border-radius:999px; background:#eee; margin-left:4px; font-size:12px; }
    .stat{ margin:6px 0; }
    .status{ margin-top:10px; font-weight:600;}
    .good{ color:#2ecc71;} .bad{ color:#e74c3c;}
  </style>
</head>
<body>
  <div class="wrap">
    <div>
      <h1>The King’s Escape</h1>
      <div class="topline">
        Move <span id="mv">0</span> | King (<span id="kx">–</span>, <span id="ky">–</span>) | Exit (<span id="ex">7</span>, <span id="ey">7</span>)
      </div>
      <div id="board" class="board"></div>
      <div style="margin-top:12px; display:flex; gap:8px;">
        <button class="btn" id="startBtn">Start</button>
        <button class="btn secondary" id="solveBtn" title="Compute earliest move to reach the exit">Solve earliest move</button>
        <span id="solveOut" class="status"></span>
      </div>
    </div>

    <aside class="legend">
      <h2>HOW TO PLAY</h2>
      <ul>
        <li>♔ <b>King (You)</b> — move one square in any direction.</li>
        <li>♟ <b>Enemy pieces</b> appear each turn.</li>
        <li>You may only step on <b>empty</b> tiles (no enemies).</li>
        <li>Reach the <b>Exit</b> coordinates to win.</li>
      </ul>
      <div class="stat">Board: 8×8 <span class="pill">Black & White</span></div>
      <div class="stat">Enemies persist once spawned.</div>
      <p style="margin-top:10px">Tip: green dots show legal moves for the King.</p>
    </aside>
  </div>

<script>
const SIZE = 8;
const boardEl = document.getElementById('board');
const mvEl = document.getElementById('mv');
const kxEl = document.getElementById('kx');
const kyEl = document.getElementById('ky');
const exEl = document.getElementById('ex');
const eyEl = document.getElementById('ey');
const startBtn = document.getElementById('startBtn');
const solveBtn = document.getElementById('solveBtn');
const solveOut = document.getElementById('solveOut');
let king = {x:0, y:0};
let exitPos = {x:7, y:7};

const A = {
  1: [ {x:2,y:2,type:'Pawn'}, {x:4,y:3,type:'Pawn'} ],
  2: [ {x:1,y:1,type:'Knight'} ],
  3: [ {x:3,y:4,type:'Bishop'} ],
  4: [ {x:5,y:5,type:'Rook'} ]
};

let moveNum = 0;
let enemies = []; 

function drawBoard() {
  boardEl.innerHTML = '';
  for (let r=0; r<SIZE; r++){
    for (let c=0; c<SIZE; c++){
      const cell = document.createElement('div');
      cell.className = 'cell ' + (((r+c)&1) ? 'black':'white');
      cell.dataset.x = c; cell.dataset.y = r;

      const e = enemies.find(p=>p.x===c && p.y===r);
      if (e) cell.textContent = '♟';


      if (king.x===c && king.y===r) cell.textContent = '♔';

      cell.addEventListener('click', ()=>onCellClick(c,r));
      boardEl.appendChild(cell);
    }
  }
  showHints();
  updateStatus();
}

function updateStatus(){
  mvEl.textContent = moveNum;
  kxEl.textContent = king.x;
  kyEl.textContent = king.y;
  exEl.textContent = exitPos.x;
  eyEl.textContent = exitPos.y;
}

function showHints(){
  const legal = legalKingMoves(king.x, king.y);
  for (const m of legal){
    const q = `.cell[data-x="${m.x}"][data-y="${m.y}"]`;
    const el = boardEl.querySelector(q);
    if (el) el.classList.add('hint');
  }
}

function cellOccupied(x,y){
  return enemies.some(e=>e.x===x && e.y===y) || (king.x===x && king.y===y);
}

function inBounds(x,y){
  return x>=0 && y>=0 && x<SIZE && y<SIZE;
}

function legalKingMoves(x,y){
  const out=[];
  for (let dx=-1; dx<=1; dx++){
    for (let dy=-1; dy<=1; dy++){
      if (dx===0 && dy===0) continue;
      const nx=x+dx, ny=y+dy;
      if (inBounds(nx,ny) && !enemies.some(e=>e.x===nx && e.y===ny)) {
        out.push({x:nx,y:ny});
      }
    }
  }
  return out;
}

function startGame(){
  moveNum = 0;
  king = {x:0,y:0};          
  enemies = [];            
  spawnEnemiesForMove(moveNum); 
  drawBoard();
  solveOut.textContent = '';
}

function spawnEnemiesForMove(m){
  if (A[m]) {
    for (const p of A[m]) {
      if (!(p.x===king.x && p.y===king.y)) {
        if (!enemies.some(e=>e.x===p.x && e.y===p.y)) enemies.push({...p});
      }
    }
  }
}

function onCellClick(x,y){
  const legal = legalKingMoves(king.x, king.y)
                 .some(m=>m.x===x && m.y===y);
  if (!legal) return;

  king = {x,y};
  moveNum++;

  spawnEnemiesForMove(moveNum);
  logMoveToServer();
  drawBoard();


  if (king.x===exitPos.x && king.y===exitPos.y) {
    solveOut.textContent = `Escaped on move ${moveNum}!`;
    solveOut.className = 'status good';
  }
}

async function logMoveToServer(){
  try{
    await fetch('?action=log', {
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ move: moveNum, king, enemies })
    });
  }catch(e){ }
}

function earliestEscape(x1,y1,x2,y2,Amap){
  const key = (x,y,t)=>`${x},${y},${t}`;
  const q = [];
  const seen = new Set();

  const enemyByT = [new Set()];
  const maxT = 64; 
  for (let t=1;t<=maxT;t++){
    const prev = new Set(enemyByT[t-1]);
    if (Amap[t]){
      for (const p of Amap[t]) prev.add(`${p.x},${p.y}`);
    }
    enemyByT[t]=prev;
  }

  const start = {x:x1,y:y1,t:0};
  if (enemyByT[0]?.has?.(`${x1},${y1}`)) return -1;
  q.push(start); seen.add(key(x1,y1,0));

  const dirs = [-1,0,1];
  while (q.length){
    const cur = q.shift();
    if (cur.x===x2 && cur.y===y2) return cur.t; 

    const nt = cur.t+1;
    if (nt>maxT) continue;
    for (let dx of dirs){
      for (let dy of dirs){
        if (dx===0 && dy===0) continue;
        const nx=cur.x+dx, ny=cur.y+dy;
        if (!inBounds(nx,ny)) continue;
        
        if (enemyByT[nt].has(`${nx},${ny}`)) continue;
        const k = key(nx,ny,nt);
        if (!seen.has(k)){
          seen.add(k); q.push({x:nx,y:ny,t:nt});
        }
      }
    }
  }
  return -1; 
}

function onSolve(){
  const m = earliestEscape(king.x, king.y, exitPos.x, exitPos.y, A);
  if (m<0){
    solveOut.textContent = 'No escape path with current enemy schedule.';
    solveOut.className = 'status bad';
  }else{
    solveOut.textContent = `Earliest escape: move ${m}`;
    solveOut.className = 'status good';
  }
}

startBtn.addEventListener('click', startGame);
solveBtn.addEventListener('click', onSolve);
startGame();
</script>
</body>
</html>
