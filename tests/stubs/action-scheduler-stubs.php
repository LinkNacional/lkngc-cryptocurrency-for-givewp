<?php
/**
 * Stubs do Action Scheduler para o ambiente de teste.
 *
 * O Action Scheduler vem embarcado no Give, mas nos testes o Give é stubado,
 * então `as_*` não existe. Sem isso, o agendamento da verificação automática
 * não teria como ser provado.
 *
 * @package Lkngc\CryptocurrencyForGivewp\Tests
 */

/**
 * Store das ações "agendadas" no teste.
 */
final class Lkngc_AS_Stub_Store {
    /** @var array<int, array<string, mixed>> Ações agendadas. */
    public static $actions = array();

    /** @var array<int, string> Chamadas de desagendamento. */
    public static $unscheduled = array();

    public static function reset(): void {
        self::$actions = array();
        self::$unscheduled = array();
    }

    /**
     * Simula a execução de uma ação: remove da fila (como o AS faz ao marcar
     * `complete`) e dispara o hook.
     *
     * Sem isso, uma ação que se reagenda apareceria duas vezes na fila do
     * teste — a antiga (que já rodou) e a nova.
     *
     * @param string            $hook Hook.
     * @param array<int, mixed> $args Args.
     *
     * @return bool Se havia ação para rodar.
     */
    public static function run(string $hook, array $args = array()): bool {
        // Busca ignorando o grupo: a ação real vive em `lkngc-crypto`, e o
        // teste não deveria ter que saber disso.
        $index = -1;

        foreach (self::$actions as $i => $action) {
            if ($action['hook'] === $hook && $action['args'] === $args) {
                $index = (int) $i;
                break;
            }
        }

        if ($index < 0) {
            return false;
        }

        // O AS marca `complete` e tira a ação da fila antes de disparar o hook.
        unset(self::$actions[$index]);
        self::$actions = array_values(self::$actions);

        do_action_ref_array($hook, $args);

        return true;
    }

    /**
     * Índice da ação igual a (hook, args, group), ou -1.
     *
     * @param string               $hook  Hook.
     * @param array<int, mixed>|null $args Args.
     * @param string               $group Grupo.
     *
     * @return int
     */
    public static function find(string $hook, $args, string $group): int {
        foreach (self::$actions as $index => $action) {
            if ($action['hook'] !== $hook || $action['group'] !== $group) {
                continue;
            }

            if (null !== $args && $action['args'] !== $args) {
                continue;
            }

            return (int) $index;
        }

        return -1;
    }
}

if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
    /**
     * @param int                  $timestamp      Primeira execução.
     * @param int                  $interval       Intervalo em segundos.
     * @param string               $hook           Hook.
     * @param array<int, mixed>    $args           Args.
     * @param string               $group          Grupo.
     *
     * @return int ID da ação.
     */
    function as_schedule_recurring_action( $timestamp, $interval, $hook, $args = array(), $group = '' ) {
        Lkngc_AS_Stub_Store::$actions[] = array(
            'hook'      => (string) $hook,
            'args'      => (array) $args,
            'group'     => (string) $group,
            'interval'  => (int) $interval,
            'timestamp' => (int) $timestamp,
        );

        return count( Lkngc_AS_Stub_Store::$actions );
    }
}

if ( ! function_exists( 'as_schedule_single_action' ) ) {
    /**
     * @param int               $timestamp Quando executar.
     * @param string            $hook      Hook.
     * @param array<int, mixed> $args      Args.
     * @param string            $group     Grupo.
     *
     * @return int
     */
    function as_schedule_single_action( $timestamp, $hook, $args = array(), $group = '' ) {
        Lkngc_AS_Stub_Store::$actions[] = array(
            'hook'      => (string) $hook,
            'args'      => (array) $args,
            'group'     => (string) $group,
            'interval'  => 0,
            'timestamp' => (int) $timestamp,
        );

        return count( Lkngc_AS_Stub_Store::$actions );
    }
}

if ( ! function_exists( 'as_has_scheduled_action' ) ) {
    /**
     * @param string                $hook  Hook.
     * @param array<int, mixed>|null $args  Args.
     * @param string                $group Grupo.
     *
     * @return bool
     */
    function as_has_scheduled_action( $hook, $args = null, $group = '' ) {
        return Lkngc_AS_Stub_Store::find( (string) $hook, $args, (string) $group ) >= 0;
    }
}

if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
    /**
     * @param string                 $hook  Hook.
     * @param array<int, mixed>|null $args  Args.
     * @param string                 $group Grupo.
     *
     * @return void
     */
    function as_unschedule_all_actions( $hook, $args = null, $group = '' ) {
        Lkngc_AS_Stub_Store::$unscheduled[] = (string) $hook;

        foreach ( Lkngc_AS_Stub_Store::$actions as $index => $action ) {
            if ( $action['hook'] !== (string) $hook ) {
                continue;
            }

            if ( null !== $args && $action['args'] !== $args ) {
                continue;
            }

            if ( '' !== (string) $group && $action['group'] !== (string) $group ) {
                continue;
            }

            unset( Lkngc_AS_Stub_Store::$actions[ $index ] );
        }

        Lkngc_AS_Stub_Store::$actions = array_values( Lkngc_AS_Stub_Store::$actions );
    }
}
