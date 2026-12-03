<?php
declare(strict_types=1);
session_start();

const DATA_FILE = __DIR__ . '/data/tasks.json';

function loadTasks(): array {
    if (!file_exists(DATA_FILE)) {
        return [];
    }
    $json = file_get_contents(DATA_FILE);
    $tasks = json_decode($json ?: '[]', true);
    return is_array($tasks) ? $tasks : [];
}

function saveTasks(array $tasks): void {
    file_put_contents(
        DATA_FILE,
        json_encode(array_values($tasks), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectTo(string $status = 'all'): never {
    header('Location: index.php?status=' . urlencode($status));
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$tasks = loadTasks();
$status = $_GET['status'] ?? 'all';
if (!in_array($status, ['all', 'active', 'done'], true)) {
    $status = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        exit('Ошибка проверки запроса. Обновите страницу.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $dueDate = trim($_POST['due_date'] ?? '');

        if ($title === '') {
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'Введите название задачи.'];
        } else {
            $tasks[] = [
                'id' => bin2hex(random_bytes(8)),
                'title' => mb_substr($title, 0, 120),
                'description' => $description,
                'due_date' => $dueDate,
                'done' => false,
                'created_at' => date('c')
            ];
            saveTasks($tasks);
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Задача добавлена.'];
        }
        redirectTo();
    }

    if ($action === 'toggle' || $action === 'delete' || $action === 'edit') {
        $id = $_POST['id'] ?? '';
        foreach ($tasks as $key => $task) {
            if (($task['id'] ?? '') !== $id) continue;

            if ($action === 'toggle') {
                $tasks[$key]['done'] = !($task['done'] ?? false);
            } elseif ($action === 'delete') {
                unset($tasks[$key]);
            } elseif ($action === 'edit') {
                $title = trim($_POST['title'] ?? '');
                if ($title === '') {
                    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Название задачи обязательно.'];
                    redirectTo();
                }
                $tasks[$key]['title'] = mb_substr($title, 0, 120);
                $tasks[$key]['description'] = trim($_POST['description'] ?? '');
                $tasks[$key]['due_date'] = trim($_POST['due_date'] ?? '');
            }
            break;
        }
        saveTasks($tasks);
        $_SESSION['flash'] = ['type' => 'success', 'text' => 'Изменения сохранены.'];
        redirectTo();
    }

    if ($action === 'clear_completed') {
        $tasks = array_filter($tasks, fn($task) => empty($task['done']));
        saveTasks($tasks);
        $_SESSION['flash'] = ['type' => 'success', 'text' => 'Выполненные задачи удалены.'];
        redirectTo();
    }
}

$editId = $_GET['edit'] ?? '';
$editingTask = null;
if ($editId !== '') {
    foreach ($tasks as $task) {
        if (($task['id'] ?? '') === $editId) {
            $editingTask = $task;
            break;
        }
    }
}

$total = count($tasks);
$completed = count(array_filter($tasks, fn($task) => !empty($task['done'])));
$active = $total - $completed;

$visibleTasks = array_filter($tasks, function ($task) use ($status) {
    if ($status === 'active') return empty($task['done']);
    if ($status === 'done') return !empty($task['done']);
    return true;
});
$visibleTasks = array_reverse($visibleTasks);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Планер задач</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="shell">
    <header class="topbar">
        <a class="brand" href="index.php"><span class="brand-mark">✓</span> Планер задач</a>
    </header>

    <?php if ($flash): ?>
        <div class="notice <?= e($flash['type']) ?>"><?= e($flash['text']) ?></div>
    <?php endif; ?>

    <section class="stats">
        <a class="stat <?= $status === 'all' ? 'selected' : '' ?>" href="?status=all"><b><?= $total ?></b><span>Всего</span></a>
        <a class="stat <?= $status === 'active' ? 'selected' : '' ?>" href="?status=active"><b><?= $active ?></b><span>Активные</span></a>
        <a class="stat <?= $status === 'done' ? 'selected' : '' ?>" href="?status=done"><b><?= $completed ?></b><span>Выполнено</span></a>
    </section>

    <section class="panel">
        <h2><?= $editingTask ? 'Редактировать задачу' : 'Новая задача' ?></h2>
        <form method="post" class="add-form">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <?php if ($editingTask): ?>
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?= e($editingTask['id']) ?>">
            <?php else: ?>
                <input type="hidden" name="action" value="add">
            <?php endif; ?>
            <input name="title" maxlength="120" placeholder="Например: подготовить презентацию"
                   value="<?= e($editingTask['title'] ?? '') ?>" required>
            <input name="description" placeholder="Краткое описание (необязательно)"
                   value="<?= e($editingTask['description'] ?? '') ?>">
            <div class="form-bottom">
                <label class="date-label">Срок
                    <input type="date" name="due_date" value="<?= e($editingTask['due_date'] ?? '') ?>">
                </label>
                <div class="form-actions">
                    <?php if ($editingTask): ?><a class="secondary" href="index.php">Отмена</a><?php endif; ?>
                    <button class="primary" type="submit"><?= $editingTask ? 'Сохранить' : '＋ Добавить задачу' ?></button>
                </div>
            </div>
        </form>
    </section>

    <section class="task-section">
        <div class="section-heading">
            <h2><?= $status === 'active' ? 'Активные задачи' : ($status === 'done' ? 'Выполненные задачи' : 'Ваш список') ?></h2>
            <?php if ($completed > 0): ?>
                <form method="post" onsubmit="return confirm('Удалить все выполненные задачи?')">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <input type="hidden" name="action" value="clear_completed">
                    <button class="text-button" type="submit">Очистить выполненные</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($visibleTasks): ?>
            <div class="task-list">
            <?php foreach ($visibleTasks as $task): ?>
                <article class="task-card <?= !empty($task['done']) ? 'completed' : '' ?>">
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= e($task['id']) ?>">
                        <button class="check" title="Изменить статус" type="submit"><?= !empty($task['done']) ? '✓' : '' ?></button>
                    </form>
                    <div class="task-content">
                        <h3><?= e($task['title']) ?></h3>
                        <?php if (!empty($task['description'])): ?><p><?= e($task['description']) ?></p><?php endif; ?>
                        <?php if (!empty($task['due_date'])): ?><small>Срок: <?= e($task['due_date']) ?></small><?php endif; ?>
                    </div>
                    <div class="task-actions">
                        <a href="?edit=<?= urlencode($task['id']) ?>">Изменить</a>
                        <form method="post" onsubmit="return confirm('Удалить задачу?')">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= e($task['id']) ?>">
                            <button class="delete" type="submit">Удалить</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty"><div>✦</div><h3>Здесь пока пусто</h3><p>Добавьте первую задачу — и начните наводить порядок.</p></div>
        <?php endif; ?>
    </section>
    <footer>Введение в проф. деятельность Тиселько</footer>
</main>
</body>
</html>
