(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn();
    else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    var adminConfig = window.BfCamelCRMAdmin || {};
    var adminStrings = adminConfig.strings || {};

    document.addEventListener('click', function (event) {
      var control = event.target.closest('[data-bfcamel-confirm]');
      if (!control) return;
      var message = control.getAttribute('data-bfcamel-confirm-message') || adminStrings.confirm || 'Are you sure you want to continue?';
      if (!window.confirm(message)) event.preventDefault();
    });

    document.querySelectorAll('.bfcamel-crm-select-all').forEach(function (toggle) {
      toggle.addEventListener('change', function () {
        var form = toggle.closest('form');
        if (!form) return;
        form.querySelectorAll('tbody .check-column input[type="checkbox"]').forEach(function (checkbox) {
          checkbox.checked = toggle.checked;
        });
      });
    });

    function tagsForScope(scope) {
      return scope === 'contact' ? (adminConfig.contactTags || []) : (adminConfig.submissionTags || []);
    }

    function makeTagPicker(input, scope) {
      if (!input || input.dataset.bfcamelPicker === '1') return;
      input.dataset.bfcamelPicker = '1';
      input.type = 'hidden';
      var select = document.createElement('select');
      select.multiple = true;
      select.className = 'bfcamel-crm-tag-picker';
      select.setAttribute('aria-label', adminStrings.tagPicker || 'Select tags');
      var current = String(input.value || '').split(',').map(function (value) { return value.trim(); }).filter(Boolean);
      tagsForScope(scope).forEach(function (tag) {
        var option = document.createElement('option');
        option.value = tag.name;
        option.textContent = tag.name;
        option.selected = current.indexOf(tag.name) !== -1;
        select.appendChild(option);
      });
      select.addEventListener('change', function () {
        input.value = Array.from(select.selectedOptions).map(function (option) { return option.value; }).join(', ');
      });
      input.parentNode.insertBefore(select, input.nextSibling);
    }

    var page = new URLSearchParams(window.location.search).get('page') || '';
    var scope = page.indexOf('contacts') !== -1 ? 'contact' : 'submission';
    window.BfCamelCRMEnhance = function (container) {
      container.querySelectorAll('input[name="tags"]').forEach(function (input) { makeTagPicker(input, scope); });
    };
    document.querySelectorAll('input[name="tags"]').forEach(function (input) { makeTagPicker(input, scope); });
    document.querySelectorAll('input[name="bulk_tags"]').forEach(function (input) { makeTagPicker(input, scope); });

    var root = document.getElementById('bfcamel-crm-builder');
    var hidden = document.getElementById('bfcamel-crm-schema-json');
    if (!root || !hidden || typeof window.BfCamelCRMBuilder === 'undefined') return;

    var labels = window.BfCamelCRMBuilder.labels || {};
    var schema = Array.isArray(window.BfCamelCRMBuilder.schema)
      ? JSON.parse(JSON.stringify(window.BfCamelCRMBuilder.schema))
      : [];

    var types = window.BfCamelCRMBuilder.types || {};
    var mappings = [
      ['submission_only', labels.submissionOnly || 'Submission only'],
      ['contact.name', labels.contactName || 'Contact: name'],
      ['contact.email', labels.contactEmail || 'Contact: email'],
      ['contact.phone', labels.contactPhone || 'Contact: phone'],
      ['contact.organization', labels.contactOrganization || 'Contact: organization'],
      ['contact.city', labels.contactCity || 'Contact: city'],
      ['contact.social_page', labels.contactSocialPage || 'Contact: social page'],
      ['contact.custom', labels.contactCustom || 'Contact: custom field']
    ];

    var widths = [
      ['100', '100%'],
      ['50', '50%'],
      ['33', '33%'],
      ['25', '25%']
    ];

    function fieldTemplate(type) {
      var n = 'field_' + Math.random().toString(36).slice(2, 9);
      var base = {
        name: n,
        type: type || 'text',
        label: '',
        required: false,
        width: '100',
        placeholder: '',
        mapping: 'submission_only',
        custom_key: '',
        css_class: '',
        options: []
      };

      if (type === 'consent_personal_data') {
        base.name = 'consent_personal_data_' + Math.random().toString(36).slice(2, 6);
        base.label = labels.personalDataDefault || 'I consent to {personal_data_consent} and confirm that I have read the {privacy_policy}.';
        base.required = true;
      } else if (type === 'consent_marketing') {
        base.name = 'consent_marketing_' + Math.random().toString(36).slice(2, 6);
        base.label = labels.marketingDefault || 'I consent to receive informational and marketing messages under the {marketing_consent}.';
      } else if (type === 'html') {
        base.name = 'content_' + Math.random().toString(36).slice(2, 7);
        base.label = '<h3>' + (labels.sectionTitle || 'Section title') + '</h3><p>' + (labels.sectionHelp || 'Add explanatory text here.') + '</p>';
      }
      return base;
    }

    function el(tag, className, text) {
      var node = document.createElement(tag);
      if (className) node.className = className;
      if (typeof text !== 'undefined') node.textContent = text;
      return node;
    }

    function inputRow(labelText, input, helpText) {
      var label = el('label', 'bfcamel-crm-builder-control');
      var span = el('span', '', labelText || '');
      label.appendChild(span);
      label.appendChild(input);
      if (helpText) label.appendChild(el('small', 'description', helpText));
      return label;
    }

    function makeSelect(options, value) {
      var select = document.createElement('select');
      options.forEach(function (item) {
        var option = document.createElement('option');
        option.value = item[0];
        option.textContent = item[1];
        if (String(item[0]) === String(value)) option.selected = true;
        select.appendChild(option);
      });
      return select;
    }

    var editor = document.getElementById('bfcamel-crm-form-editor');
    var draftError = document.getElementById('bfcamel-crm-draft-error');
    var selectedField = schema[0] || null;
    var dirty = false;
    var displayTypes = BfCamelCRMBuilder.displayTypes || {};

    function sync() {
      hidden.value = JSON.stringify(schema);
      editor.querySelectorAll('[data-display-field]').forEach(function (select) {
        var value = select.value;
        var allowed = displayTypes[select.dataset.displayField] || [];
        var options = [[ '', select.options[0].textContent ]];
        schema.forEach(function (field) {
          if (allowed.indexOf(field.type) !== -1) options.push([field.name, field.label || field.name]);
        });
        if (value && !options.some(function (option) { return option[0] === value; })) options.push([value, value]);
        select.replaceChildren.apply(select, Array.from(makeSelect(options, value).options));
      });
    }

    function fieldLabel(field) {
      var label = field.type === 'html' ? '' : (field.label || '').trim();
      return label || types[field.type] || field.type;
    }

    function mappingValue(field) {
      if (field.mapping === 'contact.custom' && field.custom_key === 'city') return 'contact.city';
      if (field.mapping === 'contact.custom' && field.custom_key === 'social_page') return 'contact.social_page';
      return field.mapping || 'submission_only';
    }

    function applyMapping(field, value) {
      if (value === 'contact.city') {
        field.mapping = 'contact.custom';
        field.custom_key = 'city';
        return;
      }
      if (value === 'contact.social_page') {
        field.mapping = 'contact.custom';
        field.custom_key = 'social_page';
        return;
      }
      if (value === 'contact.custom' && (field.custom_key === 'city' || field.custom_key === 'social_page')) {
        field.custom_key = '';
      }
      if (value !== 'contact.custom') field.custom_key = '';
      field.mapping = value;
    }

    function render() {
      root.innerHTML = '';
      schema.forEach(function (field, index) {
        var card = el('div', 'bfcamel-crm-builder-field');
        card.dataset.index = String(index);

        var head = el('div', 'bfcamel-crm-builder-field__head');
        var title = el('button', 'button-link bfcamel-crm-field-toggle', fieldLabel(field));
        title.type = 'button';
        title.setAttribute('aria-expanded', String(selectedField === field));
        title.addEventListener('click', function () {
          selectedField = selectedField === field ? null : field;
          render();
          root.children[index].querySelector('.bfcamel-crm-field-toggle').focus();
        });
        var actions = el('div', 'bfcamel-crm-builder-actions');

        var up = el('button', 'button button-small', '↑');
        up.type = 'button';
        up.setAttribute('aria-label', labels.moveUp || 'Move up');
        up.disabled = index === 0;
        up.addEventListener('click', function () {
          if (index < 1) return;
          var tmp = schema[index - 1];
          schema[index - 1] = schema[index];
          schema[index] = tmp;
          dirty = true;
          render();
          root.children[index - 1].querySelector('.bfcamel-crm-field-toggle').focus();
        });

        var down = el('button', 'button button-small', '↓');
        down.type = 'button';
        down.setAttribute('aria-label', labels.moveDown || 'Move down');
        down.disabled = index === schema.length - 1;
        down.addEventListener('click', function () {
          if (index >= schema.length - 1) return;
          var tmp = schema[index + 1];
          schema[index + 1] = schema[index];
          schema[index] = tmp;
          dirty = true;
          render();
          root.children[index + 1].querySelector('.bfcamel-crm-field-toggle').focus();
        });

        var remove = el('button', 'button button-small button-link-delete', labels.remove || 'Remove');
        remove.type = 'button';
        remove.addEventListener('click', function () {
          schema.splice(index, 1);
          if (selectedField === field) selectedField = schema[Math.min(index, schema.length - 1)] || null;
          dirty = true;
          render();
        });

        actions.appendChild(up);
        actions.appendChild(down);
        actions.appendChild(remove);
        head.appendChild(title);
        head.appendChild(actions);
        card.appendChild(head);

        var grid = el('div', 'bfcamel-crm-builder-grid');
        grid.hidden = selectedField !== field;
        grid.id = 'bfcamel-crm-fields-' + index;
        title.setAttribute('aria-controls', grid.id);
        var advanced = el('details', 'bfcamel-crm-builder-advanced');
        advanced.appendChild(el('summary', '', labels.advanced || 'Advanced field settings'));

        var labelInput;
        if (field.type === 'html') {
          labelInput = document.createElement('textarea');
          labelInput.rows = 5;
        } else {
          labelInput = document.createElement('textarea');
          labelInput.rows = 2;
        }
        labelInput.value = field.label || '';
        labelInput.addEventListener('input', function () {
          field.label = labelInput.value;
          title.textContent = fieldLabel(field);
          sync();
        });
        grid.appendChild(inputRow(labels.label || 'Label / text', labelInput));

        var keyInput = document.createElement('input');
        keyInput.type = 'text';
        keyInput.value = field.name || '';
        keyInput.required = field.type !== 'html';
        keyInput.addEventListener('input', function () {
          field.name = keyInput.value.toLowerCase().replace(/[^a-z0-9_\-]/g, '_');
          keyInput.value = field.name;
          sync();
        });
        advanced.appendChild(inputRow(labels.key || 'Field key', keyInput, labels.keyHelp || 'A stable technical identifier used in saved submissions. It does not change when CRM mapping changes.'));

        if (field.type !== 'html') {
          var placeholder = document.createElement('input');
          placeholder.type = 'text';
          placeholder.value = field.placeholder || '';
          placeholder.addEventListener('input', function () {
            field.placeholder = placeholder.value;
            sync();
          });
          advanced.appendChild(inputRow(labels.placeholder || 'Placeholder / hidden value', placeholder));

          var width = makeSelect(widths, field.width || '100');
          width.addEventListener('change', function () {
            field.width = width.value;
            sync();
          });
          advanced.appendChild(inputRow(labels.width || 'Width', width));

          var cssClass = document.createElement('input');
          cssClass.type = 'text';
          cssClass.value = field.css_class || '';
          cssClass.placeholder = 'my-custom-field';
          cssClass.addEventListener('input', function () {
            field.css_class = cssClass.value.replace(/[^a-zA-Z0-9_\- ]/g, ' ').replace(/\s+/g, ' ').trim();
            sync();
          });
          advanced.appendChild(inputRow(labels.cssClass || 'Field CSS class', cssClass));

          var mapping = makeSelect(mappings, mappingValue(field));
          mapping.addEventListener('change', function () {
            applyMapping(field, mapping.value);
            render();
          });
          grid.appendChild(inputRow(labels.mapping || 'CRM mapping', mapping, labels.mappingHelp || 'Select where this value is saved in the contact. The field key remains unchanged.'));

          if (field.mapping === 'contact.custom' && field.custom_key !== 'city' && field.custom_key !== 'social_page') {
            var custom = document.createElement('input');
            custom.type = 'text';
            custom.value = field.custom_key || '';
            custom.placeholder = field.name || 'custom_field';
            custom.addEventListener('input', function () {
              field.custom_key = custom.value.toLowerCase().replace(/[^a-z0-9_\-]/g, '_');
              custom.value = field.custom_key;
              sync();
            });
            grid.appendChild(inputRow(labels.customKey || 'Custom field key', custom));
          }

          var requiredWrap = el('label', 'bfcamel-crm-builder-check');
          var required = document.createElement('input');
          required.type = 'checkbox';
          required.checked = !!field.required;
          required.addEventListener('change', function () {
            field.required = required.checked;
            sync();
          });
          requiredWrap.appendChild(required);
          requiredWrap.appendChild(document.createTextNode(' ' + (labels.required || 'Required')));
          grid.appendChild(requiredWrap);
        }

        if (['select', 'radio', 'checkbox'].indexOf(field.type) !== -1) {
          var options = document.createElement('textarea');
          options.rows = 5;
          options.value = Array.isArray(field.options) ? field.options.join('\n') : '';
          options.addEventListener('input', function () {
            field.options = options.value.split(/\r?\n/).map(function (v) { return v.trim(); }).filter(Boolean);
            sync();
          });
          grid.appendChild(inputRow(labels.options || 'Options, one per line', options));
        }

        grid.appendChild(advanced);
        card.appendChild(grid);
        root.appendChild(card);
      });
      sync();
    }

    document.querySelectorAll('.bfcamel-crm-add-field-button').forEach(function (button) {
      button.addEventListener('click', function () {
        selectedField = fieldTemplate(button.dataset.type || 'text');
        schema.push(selectedField);
        dirty = true;
        render();
        root.lastElementChild.querySelector('.bfcamel-crm-field-toggle').focus();
      });
    });

    function showError(message) {
      draftError.querySelector('p').textContent = message;
      draftError.hidden = false;
    }

    var pending = false;
    editor.addEventListener('change', function (event) { if (event.target !== previewSize) dirty = true; });
    editor.addEventListener('input', function (event) { if (event.target !== previewSize) dirty = true; });
    editor.addEventListener('submit', function (event) {
      sync();
      if (!window.fetch) {
        dirty = false;
        return;
      }
      event.preventDefault();
      if (pending) return;
      var operation = event.submitter ? event.submitter.value : 'save';
      if (operation === 'publish' && dirty) {
        showError(labels.saveFirst);
        return;
      }
      draftError.hidden = true;
      var body = new FormData(editor);
      body.set('draft_operation', operation);
      body.set('response_format', 'json');
      pending = true;
      fetch(editor.action, {method: 'POST', credentials: 'same-origin', body: body})
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (!result.success) {
            showError(result.data && result.data.message || labels.saveError);
            return;
          }
          dirty = false;
          window.location.assign(result.data.url);
        })
        .catch(function () { showError(labels.saveError); })
        .finally(function () { pending = false; });
    });

    window.addEventListener('beforeunload', function (event) {
      if (!dirty) return;
      event.preventDefault();
      event.returnValue = adminStrings.unsaved || 'You have unsaved changes.';
    });

    var previewSize = document.getElementById('bfcamel-crm-preview-size');
    if (previewSize) {
      var previewFrame = document.querySelector('.bfcamel-crm-preview-frame');
      previewSize.addEventListener('change', function () {
        previewFrame.classList.toggle('is-mobile', previewSize.value === 'mobile');
      });
    }

    render();
  });
})();

