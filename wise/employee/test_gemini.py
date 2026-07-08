from google import genai

client = genai.Client(api_key="AIzaSyAmLLIohwOTBRLZ68FVw0xuNGSkbL-VGTs")

models = client.models.list()

for m in models:
    print(m.name)
    