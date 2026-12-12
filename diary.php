<?php

$today = date('Y-m-d');
$month = field($_GET, 'month');
$firstDay = strtotime($month . '-01');

if ($firstDay === false || date('Y-m', $firstDay) !== $month) {
    $month = date('Y-m');
    $firstDay = strtotime($month . '-01');
}

$moods = [1 => '😞', '🙁', '😐', '🙂', '😄'];
$filters = ['all' => 'Все', '1-2' => '1–2', 1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'];
$filter = field($_GET, 'filter');

if (!isset($filters[$filter])) {
    $filter = 'all';
}

$monthUrl = '?month=' . $month . '&filter=' . $filter;
$query = $database->prepare('SELECT * FROM entries WHERE user_id = ? ORDER BY entry_date DESC');
$query->execute([$accountId]);

$entries = [];
$monthlyEntries = [];
$moodSum = 0;

foreach ($query as $entry) {
    $entryDate = $entry['entry_date'];
    $entries[$entryDate] = $entry;

    if (str_starts_with($entryDate, $month)) {
        $monthlyEntries[$entryDate] = $entry;
        $moodSum += $entry['mood'];
    }
}

$editDate = field($_GET, 'edit');
$editing = isset($monthlyEntries[$editDate]);
$date = $editing ? $editDate : $today;
$mood = $entries[$date]['mood'] ?? 0;
$comment = $entries[$date]['comment'] ?? '';

if ($action === 'save' || $action === 'edit') {
    $mood = field($_POST, 'mood');
    $comment = field($_POST, 'comment');
    $length = iconv_strlen($comment, 'UTF-8');

    if ($action === 'edit' && !$editing) {
        $error = 'Запись не найдена.';
    } elseif (!isset($moods[$mood])) {
        $error = 'Выбери настроение от 1 до 5.';
    } elseif ($length === false || $length > 200) {
        $error = 'Сократите комментарий до 200 символов.';
    } else {
        $comment = trim($comment);

        if ($action === 'edit') {
            $query = $database->prepare('UPDATE entries SET mood = ?, comment = ?
                WHERE user_id = ? AND entry_date = ?');
            $query->execute([$mood, $comment, $accountId, $editDate]);
        } else {
            $query = $database->prepare('INSERT INTO entries (user_id, entry_date, mood, comment)
                VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE mood = ?, comment = ?');
            $query->execute([$accountId, $today, $mood, $comment, $mood, $comment]);
        }

        $_SESSION['saved'] = true;
        $returnMonth = $action === 'edit' ? $month : date('Y-m');
        go('?month=' . $returnMonth . '&filter=' . $filter);
    }
}

if ($action === 'delete') {
    $deleteDate = field($_POST, 'date');

    if (isset($monthlyEntries[$deleteDate])) {
        $query = $database->prepare('DELETE FROM entries WHERE user_id = ? AND entry_date = ?');
        $query->execute([$accountId, $deleteDate]);
    }

    go($monthUrl);
}

$daysInMonth = (int) date('t', $firstDay);
$entryCount = count($monthlyEntries);
$average = 'Нет данных';

if ($entryCount > 0) {
    $average = number_format($moodSum / $entryCount, 1, ',', '');
}

require $projectFolder . '/header.php';
?>

<section class="account-bar">
  <strong><?= html($_SESSION['username']) ?></strong>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $csrfToken ?>">
    <button name="action" value="logout">Выйти</button>
  </form>
</section>

<section>
  <h2><?= $editing ? 'Редактирование записи' : 'Запись на сегодня' ?></h2>
  <p><?= date('d.m.Y', strtotime($date)) ?></p>

  <?php if ($error): ?>
    <p class="error-message" role="alert"><?= html($error) ?></p>
  <?php endif; ?>

  <?php if (!empty($_SESSION['saved'])): ?>
    <?php unset($_SESSION['saved']); ?>
    <p role="status">Запись сохранена.</p>
  <?php endif; ?>

  <form method="post">
    <input type="hidden" name="csrf" value="<?= $csrfToken ?>">
    <div class="mood-picker" role="group" aria-label="Настроение от 1 до 5">
      <?php foreach ($moods as $value => $emoji): ?>
        <label class="mood-<?= $value ?>">
          <input type="radio" name="mood" value="<?= $value ?>" <?= (int) $mood === $value ? 'checked' : '' ?> required>
          <?= $emoji ?> <?= $value ?>
        </label>
      <?php endforeach; ?>
    </div>
    <label for="comment">Комментарий</label>
    <textarea id="comment" name="comment" rows="3" aria-describedby="comment-count"><?= html($comment) ?></textarea>
    <p class="hint" id="comment-count">До 200 символов</p>
    <button class="main-button" name="action" value="<?= $editing ? 'edit' : 'save' ?>">Сохранить</button>

    <?php if ($editing): ?>
      <a href="<?= html($monthUrl) ?>">Отмена</a>
    <?php endif; ?>
  </form>
</section>

<section>
  <h2>Календарь</h2>
  <form class="form-row" method="get">
    <label for="month">Месяц</label>
    <input id="month" type="month" name="month" value="<?= $month ?>" required>
    <label for="mood-filter">Фильтр записей</label>
    <select id="mood-filter" name="filter">
      <?php foreach ($filters as $value => $label): ?>
        <option value="<?= $value ?>" <?= (string) $value === $filter ? 'selected' : '' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select>
    <button>Показать</button>
  </form>
  <div class="calendar">
    <?php foreach (['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'] as $weekday): ?>
      <strong><?= $weekday ?></strong>
    <?php endforeach; ?>

    <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
      <?php
      $dayDate = sprintf('%s-%02d', $month, $day);
      $dayMood = $monthlyEntries[$dayDate]['mood'] ?? '';
      $dayClass = $dayMood ? ' mood-' . $dayMood : '';
      ?>
      <span class="calendar-day<?= $dayClass ?>"
        <?php if ($day === 1): ?>style="grid-column-start: <?= date('N', $firstDay) ?>"<?php endif; ?>
        <?php if ($dayMood): ?>title="Настроение <?= $dayMood ?> из 5"<?php endif; ?>><?= $day ?></span>
    <?php endfor; ?>
  </div>
  <p>Заполнено дней: <?= $entryCount ?></p>
  <p>Среднее настроение: <?= $average ?></p>
</section>

<section>
  <h2>Записи за месяц</h2>
  <?php $found = false; ?>
  <ul>
    <?php foreach ($monthlyEntries as $entryDate => $entry): ?>
      <?php
      if ($filter !== 'all' && !in_array((string) $entry['mood'], explode('-', $filter), true)) {
          continue;
      }
      $found = true;
      ?>
      <li>
        <strong><?= date('d.m.Y', strtotime($entryDate)) ?> · <?= $moods[$entry['mood']] ?> <?= $entry['mood'] ?>/5</strong>
        <?php if ($entry['comment'] !== ''): ?>
          <p class="entry-text"><?= html($entry['comment']) ?></p>
        <?php endif; ?>
        <div class="form-row">
          <a href="<?= html($monthUrl . '&edit=' . $entryDate) ?>">Редактировать</a>
          <form method="post" onsubmit="return confirm('Удалить запись?')">
            <input type="hidden" name="csrf" value="<?= $csrfToken ?>">
            <input type="hidden" name="date" value="<?= $entryDate ?>">
            <button name="action" value="delete">Удалить</button>
          </form>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if (!$found): ?>
    <p>Записей нет.</p>
  <?php endif; ?>
</section>

<script>
  const comment = document.getElementById('comment');
  const counter = document.getElementById('comment-count');

  function showLength() {
    const length = Array.from(comment.value).length;
    const warning = length > 200 ? 'Сократите комментарий до 200 символов.' : '';
    counter.textContent = warning || length + ' / 200';
    counter.classList.toggle('error-message', warning !== '');
    comment.setCustomValidity(warning);
  }

  comment.addEventListener('input', showLength);
  showLength();
</script>
</main>
</body>
</html>
