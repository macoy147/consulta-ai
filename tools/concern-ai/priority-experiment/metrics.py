"""Fixed three-class metrics, independent of model/dependency code."""
from collections import Counter

NAMES = ("Low", "Moderate", "High")
LABELS = {name.lower(): index for index, name in enumerate(NAMES)}


def classification_metrics(truth, predictions):
    if not truth or len(truth) != len(predictions):
        raise ValueError("Nonempty, equally sized truth and prediction lists required.")
    if any(value not in range(3) for value in list(truth) + list(predictions)):
        raise ValueError("Labels must be 0=Low, 1=Moderate, 2=High.")
    matrix = [[0] * 3 for _ in range(3)]
    for actual, predicted in zip(truth, predictions):
        matrix[actual][predicted] += 1
    classes = {}
    for index, name in enumerate(NAMES):
        support = sum(matrix[index])
        predicted_count = sum(row[index] for row in matrix)
        precision = matrix[index][index] / predicted_count if predicted_count else 0.0
        recall = matrix[index][index] / support if support else 0.0
        f1 = 2 * precision * recall / (precision + recall) if precision + recall else 0.0
        classes[name] = {"label_id": index, "precision": precision, "recall": recall, "f1": f1,
                         "support": support, "predicted": predicted_count}
    counts = Counter(predictions)
    return {"records": len(truth), "accuracy": sum(matrix[i][i] for i in range(3)) / len(truth),
            "macro_precision": sum(row["precision"] for row in classes.values()) / 3,
            "macro_recall": sum(row["recall"] for row in classes.values()) / 3,
            "macro_f1": sum(row["f1"] for row in classes.values()) / 3,
            "weighted_f1": sum(row["f1"] * row["support"] for row in classes.values()) / len(truth),
            "per_class": classes, "confusion_matrix": matrix,
            "confusion_matrix_axes": {"rows": "actual", "columns": "predicted", "order": list(NAMES)},
            "prediction_distribution": {name: counts[i] for i, name in enumerate(NAMES)},
            "zero_division_policy": "Undefined class precision/recall/F1 = 0; macro average always includes all three classes."}


def training_class_weights(rows):
    counts = Counter(LABELS[row["mapped_priority"]] for row in rows)
    if any(not counts[i] for i in range(3)):
        raise ValueError("Every class must occur in the training split.")
    return [len(rows) / (3 * counts[i]) for i in range(3)]
