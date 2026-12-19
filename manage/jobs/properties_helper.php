<?php
/**
 * Renders property fields for a given service.
 * Call after including auth.php.
 *
 * @param PDO   $db
 * @param int   $serviceId
 * @param array $savedValues  key => value from job_properties
 */
function renderPropertyFields(PDO $db, int $serviceId, array $savedValues = []): void {
    $stmt = $db->prepare("SELECT * FROM service_properties WHERE service_id = ? ORDER BY sort_order ASC");
    $stmt->execute([$serviceId]);
    $fields = $stmt->fetchAll();
    if (empty($fields)) return;

    echo '<div class="col-12"><hr><p class="fw-semibold mb-2">Service Details</p></div>';

    foreach ($fields as $f) {
        $val  = $savedValues[$f['field_name']] ?? '';
        $opts = $f['field_options'] ? array_map('trim', explode(',', $f['field_options'])) : [];
        $name = 'prop[' . htmlspecialchars($f['field_name'], ENT_QUOTES) . ']';

        echo '<div class="col-md-6">';
        echo '<label class="form-label">' . htmlspecialchars($f['field_label'], ENT_QUOTES) . '</label>';

        switch ($f['field_type']) {
            case 'number':
                echo '<input type="number" name="' . $name . '" class="form-control" value="' . htmlspecialchars($val, ENT_QUOTES) . '" min="0">';
                break;

            case 'select':
                echo '<select name="' . $name . '" class="form-select">';
                echo '<option value="">— Select —</option>';
                foreach ($opts as $o) {
                    $sel = $val === $o ? ' selected' : '';
                    echo '<option value="' . htmlspecialchars($o, ENT_QUOTES) . '"' . $sel . '>' . htmlspecialchars($o, ENT_QUOTES) . '</option>';
                }
                echo '</select>';
                break;

            case 'checkbox':
                $checked = $val ? array_map('trim', explode(',', $val)) : [];
                echo '<div class="border rounded p-2">';
                foreach ($opts as $o) {
                    $chk  = in_array($o, $checked) ? ' checked' : '';
                    $cbId = 'prop_' . $f['field_name'] . '_' . preg_replace('/\W/', '_', $o);
                    echo '<div class="form-check">';
                    echo '<input class="form-check-input" type="checkbox" name="prop_cb[' . htmlspecialchars($f['field_name'], ENT_QUOTES) . '][]" value="' . htmlspecialchars($o, ENT_QUOTES) . '" id="' . $cbId . '"' . $chk . '>';
                    echo '<label class="form-check-label small" for="' . $cbId . '">' . htmlspecialchars($o, ENT_QUOTES) . '</label>';
                    echo '</div>';
                }
                echo '</div>';
                break;

            case 'textarea':
                echo '<textarea name="' . $name . '" class="form-control" rows="3">' . htmlspecialchars($val, ENT_QUOTES) . '</textarea>';
                break;

            default: // text
                echo '<input type="text" name="' . $name . '" class="form-control" value="' . htmlspecialchars($val, ENT_QUOTES) . '">';
                break;
        }

        echo '</div>';
    }
}

/**
 * Saves job property values from POST data.
 */
function saveJobProperties(PDO $db, int $jobId, int $serviceId): void {
    // Delete existing
    $db->prepare("DELETE FROM job_properties WHERE job_id = ?")->execute([$jobId]);

    $stmt = $db->prepare("SELECT field_name, field_type FROM service_properties WHERE service_id = ?");
    $stmt->execute([$serviceId]);
    $fields = $stmt->fetchAll();

    $ins = $db->prepare("INSERT INTO job_properties (job_id, field_name, value) VALUES (?,?,?)");

    foreach ($fields as $f) {
        if ($f['field_type'] === 'checkbox') {
            $vals = $_POST['prop_cb'][$f['field_name']] ?? [];
            $value = implode(', ', array_map('trim', $vals));
        } else {
            $value = trim($_POST['prop'][$f['field_name']] ?? '');
        }
        if ($value !== '') {
            $ins->execute([$jobId, $f['field_name'], $value]);
        }
    }
}

/**
 * Loads saved job property values as an associative array.
 */
function loadJobProperties(PDO $db, int $jobId): array {
    $stmt = $db->prepare("SELECT field_name, value FROM job_properties WHERE job_id = ?");
    $stmt->execute([$jobId]);
    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $result[$row['field_name']] = $row['value'];
    }
    return $result;
}

/**
 * Returns formatted property values for display (modal/detail view).
 */
function getJobPropertyDisplay(PDO $db, int $jobId, int $serviceId): array {
    $props = loadJobProperties($db, $jobId);
    if (empty($props)) return [];

    $stmt = $db->prepare("SELECT field_name, field_label FROM service_properties WHERE service_id = ? ORDER BY sort_order");
    $stmt->execute([$serviceId]);
    $fields = $stmt->fetchAll();

    $result = [];
    foreach ($fields as $f) {
        if (isset($props[$f['field_name']]) && $props[$f['field_name']] !== '') {
            $result[] = [
                'label' => $f['field_label'],
                'value' => $props[$f['field_name']],
            ];
        }
    }
    return $result;
}
