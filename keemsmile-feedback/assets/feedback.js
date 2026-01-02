(() => {
  const root = document.querySelector('.keemsmile-feedback');
  if (!root) {
    return;
  }

  const storageKey = 'keemsmileFeedbackDraft';
  const apiRoot = KeemsmileFeedback.root;
  const settings = KeemsmileFeedback.settings;

  const elements = {
    stars: root.querySelectorAll('.keemsmile-feedback__star'),
    feedback: root.querySelector('#keemsmile-feedback-text'),
    error: root.querySelector('.keemsmile-feedback__error'),
    improveOptions: root.querySelector('.keemsmile-feedback__improve-options'),
    improveText: root.querySelector('#keemsmile-improve-text'),
    followupToggle: root.querySelector('[data-action="toggle-followup"]'),
    followupPanel: root.querySelector('.keemsmile-feedback__followup'),
    name: root.querySelector('#keemsmile-name'),
    email: root.querySelector('#keemsmile-email'),
    phone: root.querySelector('#keemsmile-phone'),
    pref: root.querySelector('#keemsmile-pref')
  };

  const steps = Array.from(root.querySelectorAll('.keemsmile-feedback__step'));

  const draft = loadDraft();
  let selectedRating = draft.rating || 0;

  renderStars();
  elements.feedback.value = draft.feedback || '';
  elements.improveText.value = draft.improvementComment || '';
  buildImproveOptions();
  hydrateImproveSelections();

  elements.stars.forEach((button) => {
    button.addEventListener('click', () => {
      selectedRating = Number(button.dataset.value);
      saveDraft({ rating: selectedRating });
      renderStars();
    });
  });

  root.addEventListener('click', (event) => {
    const action = event.target.dataset.action;
    if (!action) {
      return;
    }

    switch (action) {
      case 'submit-step1':
        submitStep1();
        break;
      case 'skip-share':
        showStep('followup');
        break;
      case 'skip-improve':
        submitStep2(true);
        break;
      case 'submit-step2':
        submitStep2(false);
        break;
      case 'submit-final':
        submitFinal();
        break;
      default:
        break;
    }
  });

  elements.followupToggle.addEventListener('change', (event) => {
    elements.followupPanel.hidden = !event.target.checked;
  });

  function submitStep1() {
    const feedback = elements.feedback.value.trim();
    if (!selectedRating || !feedback) {
      showError('Please provide a rating and feedback.');
      return;
    }
    clearError();

    const payload = {
      uuid: draft.uuid,
      rating: selectedRating,
      feedback
    };

    saveDraft({ rating: selectedRating, feedback });

    request('/step1', payload).then((response) => {
      if (!response) return;
      saveDraft({ sentiment: response.sentiment });
      if (response.nextStep === 'share') {
        buildShareButtons();
      }
      showStep(response.nextStep);
    });
  }

  function submitStep2(skip) {
    const improvementAreas = skip ? [] : getSelectedImproveAreas();
    const improvementComment = skip ? '' : elements.improveText.value.trim();
    saveDraft({ improvementAreas, improvementComment });

    request('/step2', {
      uuid: draft.uuid,
      improvementAreas,
      improvementComment
    }).then((response) => {
      if (!response) return;
      showStep('followup');
    });
  }

  function submitFinal() {
    const optin = elements.followupToggle.checked;
    const payload = {
      uuid: draft.uuid,
      followupOptin: optin,
      name: optin ? elements.name.value.trim() : '',
      email: optin ? elements.email.value.trim() : '',
      phone: optin ? elements.phone.value.trim() : '',
      contactPref: optin ? elements.pref.value : ''
    };

    request('/final', payload).then((response) => {
      if (!response) return;
      clearDraft();
      showStep('complete');
    });
  }

  function request(path, payload) {
    return fetch(`${apiRoot}${path}`,
      {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': KeemsmileFeedback.nonce
        },
        body: JSON.stringify(payload)
      }
    ).then((res) => {
      if (!res.ok) {
        showError('Something went wrong. Please try again.');
        return null;
      }
      return res.json();
    }).catch(() => {
      showError('Unable to submit feedback right now.');
      return null;
    });
  }

  function showStep(stepName) {
    steps.forEach((step) => {
      step.classList.toggle('keemsmile-feedback__step--active', step.dataset.step === stepName);
    });
  }

  function renderStars() {
    elements.stars.forEach((button) => {
      const value = Number(button.dataset.value);
      button.classList.toggle('is-active', value <= selectedRating);
    });
  }

  function showError(message) {
    elements.error.textContent = message;
    elements.error.hidden = false;
  }

  function clearError() {
    elements.error.textContent = '';
    elements.error.hidden = true;
  }

  function buildImproveOptions() {
    elements.improveOptions.innerHTML = '';
    settings.improveOptions.forEach((option) => {
      const wrapper = document.createElement('label');
      wrapper.className = 'keemsmile-feedback__checkbox';
      const input = document.createElement('input');
      input.type = 'checkbox';
      input.value = option;
      const span = document.createElement('span');
      span.textContent = option;
      wrapper.appendChild(input);
      wrapper.appendChild(span);
      elements.improveOptions.appendChild(wrapper);
    });
  }

  function getSelectedImproveAreas() {
    return Array.from(elements.improveOptions.querySelectorAll('input:checked')).map((input) => input.value);
  }

  function hydrateImproveSelections() {
    if (!draft.improvementAreas) {
      return;
    }
    const options = elements.improveOptions.querySelectorAll('input');
    options.forEach((option) => {
      option.checked = draft.improvementAreas.includes(option.value);
    });
  }

  function buildShareButtons() {
    const container = root.querySelector('.keemsmile-feedback__share-buttons');
    container.innerHTML = '';
    Object.values(settings.sharePlatforms).forEach((platform) => {
      if (!platform.url) {
        return;
      }
      const link = document.createElement('a');
      link.href = platform.url;
      link.target = '_blank';
      link.rel = 'noopener';
      link.className = 'keemsmile-feedback__share-link';
      link.textContent = `Share on ${platform.label}`;
      container.appendChild(link);
    });
  }

  function loadDraft() {
    const stored = localStorage.getItem(storageKey);
    if (stored) {
      try {
        return JSON.parse(stored);
      } catch (error) {
        localStorage.removeItem(storageKey);
      }
    }
    const uuid = crypto.randomUUID ? crypto.randomUUID() : `uuid-${Date.now()}-${Math.random().toString(16).slice(2)}`;
    const initial = { uuid };
    localStorage.setItem(storageKey, JSON.stringify(initial));
    return initial;
  }

  function saveDraft(update) {
    Object.assign(draft, update);
    localStorage.setItem(storageKey, JSON.stringify(draft));
  }

  function clearDraft() {
    localStorage.removeItem(storageKey);
  }
})();
