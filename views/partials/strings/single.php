<?php defined('ABSPATH') || exit; ?>

<tr class="glsr-strings__row {class}">
    <td class="glsr-strings__original column-primary">
        <button type="button" class="toggle-row">
            <span class="screen-reader-text"><?php echo _x('Show custom translation', 'admin-text', 'site-reviews'); ?></span>
        </button>
        <div>
            <p>{s1}</p>
        </div>
        <p class="row-actions">
            <span class="delete"><a href="#{index}" class="delete" aria-label="<?php echo esc_attr_x('Delete translation string', 'admin-text', 'site-reviews'); ?>"><?php echo _x('Delete', 'admin-text', 'site-reviews'); ?></a></span>
        </p>
    </td>
    <td class="glsr-strings__custom">
        <div>
            <input type="hidden" name="{prefix}[settings][strings][{index}][id]" value="{id}" data-id>
            <input type="hidden" name="{prefix}[settings][strings][{index}][s1]" value="{s1}">
            <textarea rows="2" name="{prefix}[settings][strings][{index}][s2]">{s2}</textarea>
            <span class="description">
                {desc}
                <span>{error}</span>
            </span>
        </div>
    </td>
</tr>
