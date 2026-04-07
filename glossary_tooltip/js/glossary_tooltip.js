(function (Drupal, document, window) {
  'use strict';

  var GAP = 10;
  var TOOLTIP_WIDTH = 291;
  var CARET_HALF = 13;
  var EDGE_MARGIN = 8;
  var DESC_LIMIT = 100;
  var globalListenersAttached = false;

  function getOpenTooltip() {
    return document.querySelector('.glossary-tooltip-popup.is-visible');
  }

  function closeAll() {
    var open = getOpenTooltip();
    if (open) {
      open.classList.remove('is-visible');
    }
  }

  function showTooltip(term, tooltip) {
    closeAll();

    tooltip.style.visibility = 'hidden';
    tooltip.classList.add('is-visible');
    tooltip.classList.remove('arrow-top', 'arrow-bottom');

    var termRect = term.getBoundingClientRect();
    var cardH    = tooltip.offsetHeight;
    var scrollX  = window.pageXOffset;
    var scrollY  = window.pageYOffset;
    var vpW      = document.documentElement.clientWidth;
    var vpH      = document.documentElement.clientHeight;

    var spaceAbove = termRect.top;
    var spaceBelow = vpH - termRect.bottom;
    var placeAbove = spaceAbove >= cardH + GAP && spaceAbove >= spaceBelow;

    var cardTop;
    if (placeAbove) {
      cardTop = termRect.top + scrollY - cardH - GAP;
      tooltip.classList.add('arrow-bottom');
    }
    else {
      cardTop = termRect.bottom + scrollY + GAP;
      tooltip.classList.add('arrow-top');
    }

    var termCentreX = termRect.left + termRect.width / 2;
    var cardLeft    = termCentreX - TOOLTIP_WIDTH / 2;

    if (cardLeft < EDGE_MARGIN) {
      cardLeft = EDGE_MARGIN;
    }
    else if (cardLeft + TOOLTIP_WIDTH > vpW - EDGE_MARGIN) {
      cardLeft = vpW - TOOLTIP_WIDTH - EDGE_MARGIN;
    }

    var arrowEl   = tooltip.querySelector('.glossary-tooltip-arrow');
    var arrowLeft = termCentreX - cardLeft - CARET_HALF;
    arrowLeft = Math.max(CARET_HALF, Math.min(arrowLeft, TOOLTIP_WIDTH - CARET_HALF * 3));
    if (arrowEl) {
      arrowEl.style.left = arrowLeft + 'px';
    }

    tooltip.style.top        = cardTop + 'px';
    tooltip.style.left       = (cardLeft + scrollX) + 'px';
    tooltip.style.visibility = '';
  }

  function buildTooltip(term) {
    var tid         = term.getAttribute('data-tid');
    var description = term.getAttribute('data-description') || '';
    var url         = term.getAttribute('data-url') || '';

    var popup = document.createElement('div');
    popup.className = 'glossary-tooltip-popup';
    popup.id        = 'glossary-tooltip-' + tid;
    popup.setAttribute('role', 'tooltip');

    var arrow = document.createElement('div');
    arrow.className = 'glossary-tooltip-arrow';
    popup.appendChild(arrow);

    var descEl = document.createElement('p');
    descEl.className   = 'glossary-tooltip-description';
    descEl.textContent = description;
    popup.appendChild(descEl);

    if (description.length > DESC_LIMIT && url) {
      var link = document.createElement('a');
      link.className   = 'glossary-tooltip-read-more';
      link.href        = url;
      link.textContent = 'Read more';
      popup.appendChild(link);
    }

    return popup;
  }

  Drupal.behaviors.glossaryTooltip = {
    attach: function (context) {
      var terms = context.querySelectorAll(
        '.glossary-tooltip-term:not(.glossary-tooltip-processed)'
      );

      terms.forEach(function (term) {
        term.classList.add('glossary-tooltip-processed');

        var tooltip    = buildTooltip(term);
        var leaveTimer = null;

        document.body.appendChild(tooltip);

        term.addEventListener('mouseenter', function () {
          clearTimeout(leaveTimer);
          showTooltip(term, tooltip);
        });

        term.addEventListener('mouseleave', function () {
          leaveTimer = setTimeout(function () {
            if (!tooltip.matches(':hover')) {
              closeAll();
            }
          }, 120);
        });

        tooltip.addEventListener('mouseenter', function () {
          clearTimeout(leaveTimer);
        });

        tooltip.addEventListener('mouseleave', function () {
          closeAll();
        });

        term.addEventListener('click', function (e) {
          e.stopPropagation();
          if (tooltip.classList.contains('is-visible')) {
            closeAll();
          }
          else {
            showTooltip(term, tooltip);
          }
        });

        term.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            if (tooltip.classList.contains('is-visible')) {
              closeAll();
            }
            else {
              showTooltip(term, tooltip);
            }
          }
          if (e.key === 'Escape') {
            closeAll();
          }
        });
      });

      if (!globalListenersAttached) {
        globalListenersAttached = true;

        document.addEventListener('click', function (e) {
          if (
            !e.target.closest('.glossary-tooltip-term') &&
            !e.target.closest('.glossary-tooltip-popup')
          ) {
            closeAll();
          }
        });

        window.addEventListener('resize', closeAll);
      }
    }
  };

})(Drupal, document, window);
