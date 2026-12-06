/* global wp, wpUpgradeTaskRunner */
(function () {
  'use strict'

  const HOOK_NAMESPACE = 'wp-upgrade-task-runner'
  const STATUS_COMPLETED = 'completed'
  const STATUS_PENDING = 'pending'
  const WATCH_STATUSES = ['scheduled', 'running']
  const ICON_CLASSES = ['dashicons-no', 'dashicons-clock', 'dashicons-update', 'dashicons-yes', 'spin']
  const ICON_WORKING = ['dashicons-update', 'spin']
  const ICON_FAILED = ['dashicons-no']

  const settings = {
    currentUserId: 0,
    heartbeatKey: '',
    nonceKeyName: '',
    ...(typeof wpUpgradeTaskRunner !== 'undefined' ? wpUpgradeTaskRunner : {})
  }

  // Option keys of the tasks whose state is polled via the Heartbeat API.
  const watching = new Set()

  /**
   * Get a task's "executed" icon by its option key.
   * @param {string} key
   * @return {?HTMLElement}
   */
  const getIcon = (key) => document.querySelector(`[data-task-key="${CSS.escape(key)}"]`)

  /**
   * Replace an icon's status classes.
   * @param {?HTMLElement} icon
   * @param {string[]} classes
   */
  const setIconClasses = (icon, classes) => {
    icon?.classList.remove(...ICON_CLASSES)
    icon?.classList.add(...classes)
  }

  /**
   * Show an error next to the Run link.
   * @param {HTMLElement} link
   * @param {string} message
   */
  const showError = (link, message) => {
    const error = document.createElement('span')
    error.className = 'error'
    error.textContent = ` ${message}`
    link.after(error)
  }

  /**
   * Fast heartbeats (every 5 seconds) while a task is watched, otherwise back to the default.
   * WordPress reverts "fast" after 2.5 minutes, so it's re-applied on every tick.
   */
  const setHeartbeatInterval = () => {
    window.wp?.heartbeat?.interval(watching.size > 0 ? 'fast' : 'standard')
  }

  /**
   * Start watching a task.
   * @param {string} key
   */
  const watch = (key) => {
    watching.add(key)
    setHeartbeatInterval()
  }

  /**
   * Render a task's state in its row: the "executed" icon and the title's row action.
   * @param {string} key The task's option key.
   * @param {{status: string, label: string, icon: string, message: string, percent: ?number}} state
   */
  const render = (key, state) => {
    const icon = getIcon(key)
    if (!icon) {
      return
    }

    let text = state.label
    if (state.message) {
      text += ` ${state.message}`
    }
    if (state.percent !== null && state.percent !== undefined) {
      text += ` (${state.percent}%)`
    }

    setIconClasses(icon, state.icon.split(' '))
    icon.title = text
    icon.dataset.status = state.status

    // A completed task's full row action (date & user) needs the server render; a pending task (one that
    // failed while running) gets its Run link back on reload.
    if (state.status === STATUS_COMPLETED || state.status === STATUS_PENDING) {
      text += ' — reload the page for details.'
    }

    const action = icon.closest('tr')?.querySelector('.row-actions .run')
    if (action) {
      const link = document.createElement('a')
      link.href = 'javascript:void(0)'
      link.textContent = text
      action.replaceChildren(link)
    }
  }

  /**
   * Schedule the task via AJAX.
   * @param {HTMLAnchorElement} link
   */
  const submitTaskRunner = async (link) => {
    const icon = link.closest('tr')?.querySelector('[data-task-key]')
    const body = new URLSearchParams({
      action: link.dataset.action,
      item: link.dataset.item,
      userId: settings.currentUserId,
      [settings.nonceKeyName]: link.dataset.nonce
    })

    setIconClasses(icon, ICON_WORKING)

    try {
      const response = await fetch(window.ajaxurl, { method: 'POST', body, credentials: 'same-origin' })
      const json = await response.json()
      if (json.success) {
        render(json.data.key, json.data.state)
        watch(json.data.key)
        return
      }
      setIconClasses(icon, ICON_FAILED)
      showError(link, json.data?.error ?? '')
    } catch {
      setIconClasses(icon, ICON_FAILED)
      showError(link, 'An unknown error occurred.')
    }
  }

  /**
   * Send the watched task keys with the heartbeat.
   * @param {object} data Heartbeat data (sent after the actions run).
   */
  const heartbeatSend = (data) => {
    if (watching.size > 0) {
      data[settings.heartbeatKey] = Array.from(watching)
    }
  }

  /**
   * Render the watched tasks' state from the heartbeat response; stop watching finished tasks.
   * @param {object} response
   */
  const heartbeatTick = (response) => {
    const states = response?.[settings.heartbeatKey]
    if (!states) {
      return
    }

    Object.entries(states).forEach(([key, state]) => {
      render(key, state)
      if (!WATCH_STATUSES.includes(state.status)) {
        watching.delete(key)
      }
    })
    setHeartbeatInterval()
  }

  /**
   * Open a long description's `<dialog>`; close an open one when its backdrop is clicked.
   * @param {MouseEvent} e
   * @return {boolean} Whether the click was handled.
   */
  const handleDialogClick = (e) => {
    const button = e.target.closest('.open-upgrade-task-dialog')
    if (button) {
      document.getElementById(button.dataset.dialog)?.showModal()
      return true
    }

    // A click on the backdrop targets the dialog itself, outside its box.
    if (e.target instanceof HTMLDialogElement && e.target.classList.contains('upgrade-task-dialog')) {
      const rect = e.target.getBoundingClientRect()
      const inside = e.clientX >= rect.left && e.clientX <= rect.right &&
        e.clientY >= rect.top && e.clientY <= rect.bottom
      if (!inside) {
        e.target.close()
      }
      return true
    }

    return false
  }

  /**
   * Init.
   */
  const init = () => {
    document.addEventListener('click', (e) => {
      if (handleDialogClick(e)) {
        return
      }

      const link = e.target.closest('a.wp-upgrade-task-runner-item')
      if (!link) {
        return
      }
      // The link's inline `confirm()` prevents the default action when it's cancelled.
      if (!e.defaultPrevented) {
        submitTaskRunner(link)
      }
      e.preventDefault()
    })

    // Watch tasks that were already scheduled or running when the page loaded.
    document.querySelectorAll('[data-task-key]').forEach((icon) => {
      if (WATCH_STATUSES.includes(icon.dataset.status)) {
        watch(icon.dataset.taskKey)
      }
    })

    wp.hooks.addAction('heartbeat.send', HOOK_NAMESPACE, heartbeatSend)
    wp.hooks.addAction('heartbeat.tick', HOOK_NAMESPACE, heartbeatTick)
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init)
  } else {
    init()
  }
})()
