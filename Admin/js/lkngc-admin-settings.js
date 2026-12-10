/**
 * Layout da tela de configuração do Cryptocurrency Payment for GiveWP.
 *
 * Mantém a tabela original do GiveWP intacta (o formulário precisa continuar
 * submetendo os mesmos inputs) e aplica o visual de cards + menu de abas +
 * card lateral, no mesmo padrão do plugin Pix QR Code.
 *
 * @package Lkngc_CryptocurrencyForGivewp
 */
(function () {
  'use strict'

  var translations = window.lkngcAdminTranslations || {}

  function createSidebarCard () {
    var html = translations.sidebarCardHTML || ''

    if (!html.trim()) {
      var empty = document.createElement('div')
      empty.className = 'lkn-card-container'
      return empty
    }

    var temp = document.createElement('div')
    temp.innerHTML = html

    return temp.firstElementChild || document.createElement('div')
  }

  function fieldIdFrom (row) {
    var input = row.querySelector('td input, td select, td textarea, td fieldset')

    if (!input) {
      return null
    }

    if (input.tagName.toLowerCase() === 'fieldset') {
      var inner = input.querySelector('input')
      return inner ? inner.getAttribute('id') || inner.getAttribute('name') : null
    }

    return input.getAttribute('id') || input.getAttribute('name')
  }

  function decorateRow (row) {
    var head = row.querySelector('th')
    var cell = row.querySelector('td')

    if (!head || !cell) {
      return
    }

    row.classList.add('lkngc-settings-block')
    cell.classList.add('lkngc-settings-card')

    var fieldId = fieldIdFrom(row)

    if (fieldId) {
      row.setAttribute('data-lkngc-field', fieldId)
      tagRowTab(row)
    }

    var title = head.querySelector('label')
    var titleText = title ? title.textContent.trim() : ''

    if (title) {
      title.classList.add('lkngc-block-title')
    }

    /*
     * A descricao nativa do Give (que pode conter link) e copiada para a coluna
     * lateral com innerHTML e sai do card, para o texto nao aparecer duas vezes.
     * Vale para todos os tipos, inclusive radio.
     */
    var description = cell.querySelector('.give-field-description')

    if (description) {
      var leftDescription = document.createElement('p')
      leftDescription.className = 'lkngc-left-description'
      leftDescription.innerHTML = description.innerHTML
      head.appendChild(leftDescription)

      description.parentNode.removeChild(description)
    }

    /* O card branco repete o titulo, mostra o subtitulo e o divisor do Pix. */
    var header = document.createElement('div')
    header.className = 'lkngc-card-header'

    if (titleText) {
      var cardTitle = document.createElement('label')
      cardTitle.className = 'lkngc-card-title'
      cardTitle.textContent = titleText

      if (fieldId) {
        cardTitle.setAttribute('for', fieldId)
      }

      header.appendChild(cardTitle)
    }

    var subtitle = fieldId ? (translations.subtitles || {})[fieldId] : null

    if (subtitle) {
      var cardSubtitle = document.createElement('p')
      cardSubtitle.className = 'lkngc-card-subtitle'
      cardSubtitle.textContent = subtitle
      header.appendChild(cardSubtitle)
    }

    var divider = document.createElement('div')
    divider.className = 'title-hr'
    header.appendChild(divider)

    cell.insertBefore(header, cell.firstChild)
  }

  /*
   * Campos por aba. Cada linha do form pertence a exatamente uma aba; a aba
   * Geral fica com o que nao e depuracao, e a Depuracao com os campos debug.
   */
  var TAB_FIELDS = {
    geral: [
      'lkn_give_cryptocurrency_bitcoin_wallet',
      'lkn_give_cryptocurrency_ethereum_wallet',
      'lkn_give_cryptocurrency_enable_error_margin',
      'lkn_give_cryptocurrency_error_margin'
    ],
    debug: [
      'lkn_give_cryptocurrency_debug',
      'lkn_give_cryptocurrency_debug_advanced'
    ]
  }

  var DEFAULT_TAB = 'geral'

  function tabOfField (fieldId) {
    var keys = Object.keys(TAB_FIELDS)
    var i
    var j

    for (i = 0; i < keys.length; i += 1) {
      for (j = 0; j < TAB_FIELDS[keys[i]].length; j += 1) {
        if (TAB_FIELDS[keys[i]][j] === fieldId) {
          return keys[i]
        }
      }
    }

    return DEFAULT_TAB
  }

  /**
   * Aplica a aba ativa: marca o item do menu e esconde as linhas das outras.
   * As linhas continuam no DOM e no form, so nao aparecem.
   */
  function applyTab (tab) {
    var items = document.querySelectorAll('#lkngc-crypto-menu li[data-tab]')
    var rows = document.querySelectorAll('tr[data-lkngc-tab]')
    var i

    for (i = 0; i < items.length; i += 1) {
      items[i].classList.toggle('lkngc-crypto-menu-ativo', items[i].getAttribute('data-tab') === tab)
    }

    for (i = 0; i < rows.length; i += 1) {
      rows[i].classList.toggle('lkngc-tab-hidden', rows[i].getAttribute('data-lkngc-tab') !== tab)
    }
  }

  function bindMenu () {
    var items = document.querySelectorAll('#lkngc-crypto-menu li[data-tab]')
    var i

    for (i = 0; i < items.length; i += 1) {
      items[i].addEventListener('click', function (event) {
        event.preventDefault()
        applyTab(this.getAttribute('data-tab'))
      })
    }

    applyTab(DEFAULT_TAB)
  }

  /** Marca cada linha com a aba do seu campo, para o filtro funcionar. */
  function tagRowTab (row) {
    var fieldId = row.getAttribute('data-lkngc-field')

    if (!fieldId) {
      return
    }

    row.setAttribute('data-lkngc-tab', tabOfField(fieldId))
  }

  function init () {
    var table = document.querySelector('.give-setting-tab-body-gateways')

    if (!table || document.getElementById('lkngcSettingsFlexContainer')) {
      return
    }

    var rows = table.querySelectorAll('tr')

    if (!rows.length) {
      return
    }

    Array.prototype.slice.call(rows).forEach(decorateRow)

    var container = document.createElement('div')
    container.className = 'lkngc-settings-container'

    var submitWrap = document.querySelector('.give-submit-wrap')

    var flexWrapper = document.createElement('div')
    flexWrapper.id = 'lkngcSettingsFlexContainer'

    table.parentNode.insertBefore(flexWrapper, table)
    flexWrapper.appendChild(container)
    container.appendChild(table)

    if (submitWrap) {
      container.appendChild(submitWrap)
    }

    flexWrapper.appendChild(createSidebarCard())

    bindMenu()
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init)
  } else {
    init()
  }
})()
