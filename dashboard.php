<?php
session_start();
include("db.php"); // your existing DB connection

// Require login
if(!isset($_SESSION['user_id'])){
    header("Location: index.php");
    exit();
}
$user_id = intval($_SESSION['user_id']);

// Add or Update Expense
if($_SERVER["REQUEST_METHOD"]=="POST"){
    $item = mysqli_real_escape_string($conn,$_POST['item']);
    $category = mysqli_real_escape_string($conn,$_POST['category']);
    $amount = floatval($_POST['amount']);
    $date = mysqli_real_escape_string($conn,$_POST['date']);

    if(isset($_POST['expense_id']) && !empty($_POST['expense_id'])){
        $expense_id = intval($_POST['expense_id']);
        $stmt = $conn->prepare("UPDATE expenses SET item=?, category=?, amount=?, date=? WHERE id=? AND user_id=?");
        $stmt->bind_param("ssdiii",$item,$category,$amount,$date,$expense_id,$user_id);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare("INSERT INTO expenses (user_id,item,category,amount,date) VALUES (?,?,?,?,?)");
        $stmt->bind_param("issds",$user_id,$item,$category,$amount,$date);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: dashboard.php"); exit();
}

// Delete Expense
if(isset($_GET['delete'])){
    $delete_id = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM expenses WHERE id=? AND user_id=?");
    $stmt->bind_param("ii",$delete_id,$user_id);
    $stmt->execute();
    $stmt->close();
    header("Location: dashboard.php"); exit();
}

// Fetch Expenses (all for listing)
$expenses_res = $conn->prepare("SELECT * FROM expenses WHERE user_id=? ORDER BY date DESC");
$expenses_res->bind_param("i",$user_id);
$expenses_res->execute();
$expenses = $expenses_res->get_result();

// Summary totals
$total = 0; $monthly_total = 0; $transaction_count = $expenses->num_rows;
$currentMonth = date('m'); $currentYear = date('Y');
while($row = $expenses->fetch_assoc()){
    $total += floatval($row['amount']);
    if(date('m',strtotime($row['date']))==$currentMonth && date('Y',strtotime($row['date']))==$currentYear){
        $monthly_total += floatval($row['amount']);
    }
}
$expenses->data_seek(0); // rewind for display

// Prepare weekly totals (last 7 days including today)
$weekly = []; // keyed by date YYYY-MM-DD => total
// initialize last 7 days with 0
for($i=6;$i>=0;$i--){
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $weekly[$d] = 0.0;
}
$stmt = $conn->prepare("
    SELECT DATE(date) as day, SUM(amount) as total
    FROM expenses
    WHERE user_id = ? AND DATE(date) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(date)
    ORDER BY DATE(date) ASC
");
$stmt->bind_param("i",$user_id);
$stmt->execute();
$res = $stmt->get_result();
while($r = $res->fetch_assoc()){
    $day = $r['day'];
    $weekly[$day] = floatval($r['total']);
}
$stmt->close();

// Create arrays for JS
$weekly_labels = array_keys($weekly); // dates
$weekly_values = array_values($weekly); // amounts

?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>Expense Tracker - Dashboard</title>
<link rel="stylesheet" href="style.css">
<style>
/* minimal inline styles to keep layout similar to your existing page */
body { font-family: Arial, sans-serif; margin:0; background: #f3f6ff; padding:20px; }
.container{ max-width:1100px; margin:0 auto; }
.header{ display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; }
.header h1{ margin:0; }
.logout-btn{ background:#f44336; color:#fff; padding:8px 12px; border:none; border-radius:6px; cursor:pointer; }
.grid{ display:grid; grid-template-columns:repeat(3,1fr); gap:16px; margin-bottom:18px; }
.card{ background:#fff; padding:16px; border-radius:10px; box-shadow:0 3px 10px rgba(20,20,20,0.06); }
.content{ display:grid; grid-template-columns:1fr 2fr; gap:16px; align-items:start; }
.form-card{ padding:16px; }
.expense-list{ max-height:520px; overflow:auto; }
.expense-item{ display:flex; justify-content:space-between; padding:12px 8px; border-bottom:1px dashed #eee; align-items:center; }
.badge{ padding:6px 10px; border-radius:16px; font-weight:600; font-size:12px; }
.category-food{ background:#fff3e0; color:#e65100; }
.btn-small{ padding:6px 10px; border-radius:6px; border:none; cursor:pointer; }
.edit-btn{ background:#4caf50; color:#fff; }
.delete-btn{ background:#e53935; color:#fff; text-decoration:none; padding:6px 10px; border-radius:6px; }
.chart-wrapper{ margin-bottom:16px; }
@media(max-width:900px){ .content{ grid-template-columns:1fr; } .grid{ grid-template-columns:repeat(1,1fr); } }
</style>
</head>
<body>
<div class="container">
  <div class="header">
    <h1>💰 Expense Tracker</h1>
    <form method="post" action="logout.php"><button class="logout-btn">Logout</button></form>
  </div>

  <div class="grid">
    <div class="card"><h4>Total Expenses</h4><div style="font-size:20px;font-weight:700;">₹<?php echo number_format($total,2);?></div></div>
    <div class="card"><h4>This Month</h4><div style="font-size:20px;font-weight:700;">₹<?php echo number_format($monthly_total,2);?></div></div>
    <div class="card"><h4>Transactions</h4><div style="font-size:20px;font-weight:700;"><?php echo $transaction_count;?></div></div>
  </div>

  <div class="content">
    <!-- form -->
    <div class="card form-card">
      <h3 id="form-title">Add Expense</h3>
      <form method="post" id="expenseForm">
        <input type="hidden" name="expense_id" id="expense_id">
        <div><input type="text" name="item" id="item" placeholder="Expense Name" required style="width:100%;padding:10px;margin-bottom:10px;border-radius:6px;border:1px solid #ddd;"></div>
        <div>
          <select name="category" id="category" required style="width:100%;padding:10px;margin-bottom:10px;border-radius:6px;border:1px solid #ddd;">
            <option value="">Select Category</option>
            <option value="food">Food</option>
            <option value="transport">Transport</option>
            <option value="utilities">Utilities</option>
            <option value="entertainment">Entertainment</option>
            <option value="other">Other</option>
          </select>
        </div>
        <div><input type="number" step="0.01" name="amount" id="amount" placeholder="Amount" required style="width:100%;padding:10px;margin-bottom:10px;border-radius:6px;border:1px solid #ddd;"></div>
        <div><input type="date" name="date" id="date" value="<?php echo date('Y-m-d');?>" required style="width:100%;padding:10px;margin-bottom:10px;border-radius:6px;border:1px solid #ddd;"></div>
        <div style="display:flex;gap:10px;">
          <button type="submit" style="flex:1;padding:12px;border-radius:8px;border:none;background:#667eea;color:#fff;">Save Expense</button>
          <button type="button" id="cancelEdit" style="display:none;background:#9e9e9e;color:#fff;padding:12px;border-radius:8px;border:none;">Cancel</button>
        </div>
    </form>
    </div>

    <!-- list + chart -->
    <div>
      <div class="card chart-wrapper">
        <h3>Weekly Expenses</h3>
        <canvas id="weeklyChart" style="width:100%;height:260px;"></canvas>
      </div>

      <div class="card expense-list">
        <h3>Expenses</h3>
        <?php if($expenses->num_rows == 0): ?>
          <div style="padding:20px;color:#777;">No expenses yet. Add one to get started.</div>
        <?php else: while($row = $expenses->fetch_assoc()): ?>
          <div class="expense-item">
            <div>
              <div style="font-weight:700;"><?php echo htmlspecialchars($row['item']);?></div>
              <div style="font-size:12px;color:#666;"><?php echo date('d M Y', strtotime($row['date']));?></div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
              <div style="font-weight:700;">₹<?php echo number_format($row['amount'],2);?></div>
              <button class="btn-small edit-btn"
                data-id="<?php echo $row['id'];?>"
                data-item="<?php echo htmlspecialchars($row['item']);?>"
                data-category="<?php echo $row['category'];?>"
                data-amount="<?php echo $row['amount'];?>"
                data-date="<?php echo date('Y-m-d',strtotime($row['date'])); ?>">Edit</button>
              <a class="delete-btn" href="?delete=<?php echo $row['id']; ?>" onclick="return confirm('Delete this expense?')">Delete</a>
            </div>
          </div>
        <?php endwhile; endif;?>
      </div>

    </div>
  </div>
</div>

<!-- Chart data from PHP -->
<script>
  // labels are ISO dates (YYYY-MM-DD) - we will format in JS if needed
  window.weeklyLabels = <?php echo json_encode($weekly_labels, JSON_HEX_TAG); ?>;
  window.weeklyValues = <?php echo json_encode($weekly_values, JSON_HEX_TAG); ?>;
</script>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<!-- Your separate chart renderer file -->
<script src="chart.js"></script>

<script>
// existing UI JS (edit form behavior)
const editButtons = document.querySelectorAll('.edit-btn');
const expenseForm = document.getElementById('expenseForm');
const expenseId = document.getElementById('expense_id');
const itemField = document.getElementById('item');
const categoryField = document.getElementById('category');
const amountField = document.getElementById('amount');
const dateField = document.getElementById('date');
const formTitle = document.getElementById('form-title');
const cancelBtn = document.getElementById('cancelEdit');

editButtons.forEach(btn => {
    btn.addEventListener('click', () => {
        expenseId.value = btn.dataset.id;
        itemField.value = btn.dataset.item;
        categoryField.value = btn.dataset.category;
        amountField.value = btn.dataset.amount;
        dateField.value = btn.dataset.date;
        formTitle.textContent = 'Edit Expense';
        cancelBtn.style.display = 'inline-block';
    });
});

cancelBtn.addEventListener('click', () => {
    expenseId.value = '';
    itemField.value = '';
    categoryField.value = '';
    amountField.value = '';
    dateField.value = '<?php echo date('Y-m-d');?>';
    formTitle.textContent = 'Add Expense';
    cancelBtn.style.display = 'none';
});
</script>
</body>
</html>