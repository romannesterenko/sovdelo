import 'dart:convert';
import 'package:flutter/material.dart';
import 'workspace_worker.dart';
import 'task_columns.dart';

class SyncQueuePage extends StatefulWidget {
  final WorkspaceWorker worker;
  final Future<void> Function(String) onResolve;
  const SyncQueuePage({super.key, required this.worker, required this.onResolve});
  @override
  State<SyncQueuePage> createState() => _SyncQueuePageState();
}

class _SyncQueuePageState extends State<SyncQueuePage> {
  List<Map<String,Object?>> rows = [];
  bool loading = true, acting = false, failed = false;
  int generation = 0;
  @override
  void initState() { super.initState(); widget.worker.addListener(refresh); refresh(); }
  @override
  void dispose() { widget.worker.removeListener(refresh); super.dispose(); }
  Future<void> refresh() async {
    final ticket = ++generation;
    try {
      final result = await widget.worker.store.queueOverview();
      if (mounted && ticket == generation) setState(() { rows = result; loading = false; failed = false; });
    } catch (_) {
      if (mounted && ticket == generation) setState(() { loading = false; failed = true; });
    }
  }
  Future<void> act(Future<void> Function() action) async {
    if (acting) return;
    setState(() => acting = true);
    try { await action(); }
    catch (_) { if (mounted) ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Действие не выполнено. Очередь сохранена.'))); }
    finally { if (mounted) { setState(() => acting = false); await refresh(); } }
  }
  String detail(Map<String,Object?> row) {
    switch (row['kind']) {
      case 'column':
        try {
          final fields = jsonDecode(row['fields'] as String) as Map;
          return 'Перемещение: ${TaskColumns.name(widget.worker.columns, fields['column'] as String)}';
        } catch (_) { return 'Перемещение задачи'; }
      case 'status': return 'Изменение статуса: ${row['status']}';
      case 'edit': return 'Изменение полей задачи';
      case 'create': return 'Создание задачи';
      case 'comment': return 'Отправка комментария';
      case 'attachment': return 'Отправка вложения';
      case 'label': return 'Создание метки';
      default: return 'Изменение';
    }
  }
  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    final blocked = rows.where((r) => r['blocked'] == 1).length;
    final enabled = !acting && !widget.worker.running && !widget.worker.requiresLogin;
    return Scaffold(
      appBar: AppBar(title: const Text('Очередь синхронизации')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Wrap(spacing: 8, runSpacing: 8, children: [
          Chip(avatar: const Icon(Icons.sync), label: Text('${rows.length} в очереди')),
          Chip(avatar: Icon(Icons.warning_amber, color: blocked > 0 ? colors.error : null), label: Text('$blocked заблокировано')),
        ]),
        const SizedBox(height: 12),
        Text(widget.worker.message),
        if (loading || widget.worker.running) const LinearProgressIndicator(),
        if (failed) const Text('Не удалось прочитать очередь. Попробуйте обновить.'),
        if (!loading && !failed && rows.isEmpty) const Padding(padding: EdgeInsets.symmetric(vertical: 40), child: Column(children: [Icon(Icons.cloud_done_outlined, size: 48), SizedBox(height: 12), Text('Очередь пуста')])),
        for (final row in rows) Card(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: row['blocked'] == 1 ? colors.error : colors.outlineVariant)),
          child: Padding(padding: const EdgeInsets.all(14), child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text('${row['server_id'] == null ? '' : '#${row['server_id']}  '}${row['title'] ?? 'Локальная запись'}', style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 8), Text(detail(row)),
            if (row['server_version'] != null) Text('Локальная версия: ${row['server_version']}'),
            if (row['blocked'] == 1) Text('${row['error'] ?? 'Операция заблокирована'}', style: TextStyle(color: colors.error)),
            if (row['blocked'] != 1) Text(row['dependent'] == 1 ? 'Ожидает разрешения конфликта задачи' : 'Ожидает отправки'),
            if (row['blocked'] == 1 && row['source'] == 'task') FilledButton(onPressed: enabled ? () => act(() => widget.onResolve(row['task_local_id'] as String)) : null, child: const Text('Разрешить конфликт')),
            if (row['blocked'] == 1 && row['source'] != 'task') OutlinedButton(onPressed: enabled ? () => act(() async {
              final id = row['operation_id'] as String;
              switch (row['source']) {
                case 'comment': await widget.worker.store.retryComment(id); break;
                case 'attachment': await widget.worker.store.retryAttachment(id); break;
                case 'label': await widget.worker.store.retryLabel(id); break;
              }
              widget.worker.request(manual: true);
            }) : null, child: const Text('Повторить отправку')),
          ])),
        ),
      ]),
      bottomNavigationBar: SafeArea(child: Padding(padding: const EdgeInsets.all(16), child: FilledButton.icon(
        onPressed: enabled ? () { widget.worker.request(manual: true); refresh(); } : null,
        icon: const Icon(Icons.sync), label: const Text('Синхронизировать'),
      ))),
    );
  }
}
