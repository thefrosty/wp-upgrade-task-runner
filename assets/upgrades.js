/* global jQuery, wp, wpUpgradeTaskRunner */
(function ($) {
  'use strict'

  const STATUS_COMPLETED = 'completed'
  const STATUS_PENDING = 'pending'
  const WATCH_STATUSES = ['scheduled', 'running']
  const ICON_CLASSES = 'dashicons-no dashicons-clock dashicons-update dashicons-yes spin'

  const component = {
    settings: {
      currentUserId: 0,
      heartbeatKey: '',
      nonceKeyName: ''
    },
    // Option keys of the tasks whose state is polled via the Heartbeat API.
    watching: new Set()
  }

  if (typeof wpUpgradeTaskRunner !== 'undefined') {
    $.extend(component.settings, wpUpgradeTaskRunner)
  }

  /**
   * Init component.
   */
  component.init = function () {
    $(function () {
      $(document).on('click', 'a.wp-upgrade-task-runner-item', function (e) {
        // The link's inline `confirm()` prevents the default action when it's cancelled.
        if (!e.isDefaultPrevented()) {
          component.submitTaskRunner($(this))
        }
        e.preventDefault()
      })

      // Watch tasks that were already scheduled or running when the page loaded.
      $('[data-task-key]').each(function () {
        if (WATCH_STATUSES.includes($(this).data('status'))) {
          component.watch($(this).data('task-key'))
        }
      })

      $(document)
        .on('heartbeat-send', component.heartbeatSend)
        .on('heartbeat-tick', component.heartbeatTick)
    })
  }

  /**
   * Submit the task via AJAX.
   * @param {jQuery} element
   */
  component.submitTaskRunner = function (element) {
    const data = {
      action: element.data('action'),
      item: element.data('item'),
      userId: component.settings.currentUserId
    }
    data[component.settings.nonceKeyName] = element.data('nonce')

    const icon = element.closest('tr').find('[data-task-key]')
    icon.removeClass(ICON_CLASSES).addClass('dashicons-update spin')

    $.ajax({
      type: 'POST',
      data,
      dataType: 'json',
      url: window.ajaxurl
    }).done(function (response) {
      if (response.success) {
        component.render(response.data.key, response.data.state)
        component.watch(response.data.key)
        return
      }
      icon.removeClass(ICON_CLASSES).addClass('dashicons-no')
      element.after(' <span class="error">' + component.escape(response.data?.error ?? '') + '</span>')
    }).fail(function () {
      icon.removeClass(ICON_CLASSES).addClass('dashicons-no')
      element.after(' <span class="error">An unknown error occurred.</span>')
    })
  }

  /**
   * Start watching a task, and speed up the Heartbeat while anything is watched.
   * @param {string} key
   */
  component.watch = function (key) {
    component.watching.add(key)
    component.setInterval()
  }

  /**
   * Fast heartbeats (every 5 seconds) while a task is watched, otherwise back to the default.
   * WordPress reverts "fast" after 2.5 minutes, so it's re-applied on every tick.
   */
  component.setInterval = function () {
    if (typeof wp === 'undefined' || !wp.heartbeat) {
      return
    }
    wp.heartbeat.interval(component.watching.size > 0 ? 'fast' : 'standard')
  }

  /**
   * Send the watched task keys with the heartbeat.
   * @param {Event} e
   * @param {object} data
   */
  component.heartbeatSend = function (e, data) {
    if (component.watching.size > 0) {
      data[component.settings.heartbeatKey] = Array.from(component.watching)
    }
  }

  /**
   * Render the watched tasks' state from the heartbeat response; stop watching finished tasks.
   * @param {Event} e
   * @param {object} data
   */
  component.heartbeatTick = function (e, data) {
    const states = data[component.settings.heartbeatKey]
    if (!states) {
      return
    }

    $.each(states, function (key, state) {
      component.render(key, state)
      if (!WATCH_STATUSES.includes(state.status)) {
        component.watching.delete(key)
      }
    })
    component.setInterval()
  }

  /**
   * Render a task's state in its row: the "executed" icon and the title's row action.
   * @param {string} key The task's option key.
   * @param {{status: string, label: string, icon: string, message: string, percent: ?number}} state
   */
  component.render = function (key, state) {
    const icon = $('[data-task-key="' + key + '"]')
    const row = icon.closest('tr')
    let text = state.label

    if (state.message) {
      text += ' ' + state.message
    }
    if (state.percent !== null && state.percent !== undefined) {
      text += ' (' + state.percent + '%)'
    }

    icon.removeClass(ICON_CLASSES)
      .addClass(state.icon)
      .attr('title', text)
      .attr('data-status', state.status)
      .data('status', state.status)

    // A completed task's full row action (date & user) needs the server render; a pending task (one that
    // failed while running) gets its Run link back on reload.
    if (state.status === STATUS_COMPLETED || state.status === STATUS_PENDING) {
      text += ' — reload the page for details.'
    }
    row.find('.row-actions .run').html(
      '<a href="javascript:void(0)">' + component.escape(text) + '</a>'
    )
  }

  /**
   * Escape text for HTML.
   * @param {string} text
   * @return {string}
   */
  component.escape = function (text) {
    return $('<div>').text(text).html()
  }

  component.init()
})(jQuery)
